<?php

namespace App\Http\Controllers;

use App\Exceptions\BusinessException;
use App\Models\Customer;
use App\Models\SlaPolicy;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\Website;
use App\Models\WebsiteDomain;
use App\Rules\SafeUrl;
use App\Services\Audit;
use App\Support\SecretScrubber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WebsiteController extends Controller
{
    public function show(Request $request, Website $website)
    {
        $this->check($request, $website);
        $history = Ticket::visibleTo($request->user())->where('website_id', $website->id);
        $ids = $request->user()->customerIds();

        return view('websites.show', [
            'website' => $website->load(['customer', 'domains', 'services.slaPolicy', 'snapshots.creator', 'accessGrants', 'defaultTeam']),
            'tickets' => (clone $history)->with(['category', 'assignee'])->latest('received_at')->paginate(20),
            'repeats' => (clone $history)->join('categories', 'categories.id', '=', 'tickets.category_id')->where('tickets.received_at', '>', now()->subMonths(6))->groupBy('categories.id', 'categories.code', 'categories.name')
                ->havingRaw('COUNT(*) > 1')->select('categories.code', 'categories.name', DB::raw('COUNT(*) total'))->orderByDesc('total')->toBase()->get(),
            'teams' => Team::where('is_active', true)->get(), 'policies' => SlaPolicy::where('is_active', true)->whereNotNull('approved_at')->get(),
            'customers' => Customer::where('is_active', true)->whereKeyNot($website->customer_id)->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, Customer $customer)
    {
        abort_unless($request->user()->canSeeCustomer($customer->id), 404);
        $website = DB::transaction(function () use ($request, $customer) {
            [$data, $domains] = $this->validated($request);
            $website = Website::create($data + ['customer_id' => $customer->id]);
            $this->syncDomains($website, $domains);
            Audit::changes('website_saved', $website);

            return $website;
        });

        return $this->done($request, ['message' => 'Đã tạo website.'], route('websites.show', $website), 201);
    }

    public function update(Request $request, Website $website)
    {
        $this->check($request, $website, true);
        DB::transaction(function () use ($request, $website) {
            [$data, $domains] = $this->validated($request);
            $website->update($data);
            $this->syncDomains($website, $domains);
            Audit::changes('website_saved', $website);
        });

        return $this->done($request, ['message' => 'Đã lưu website.']);
    }

    public function saveService(Request $request, Website $website)
    {
        $this->check($request, $website, true);
        $data = $request->validate([
            'id' => ['nullable', 'integer'], 'kind' => ['required', Rule::in(array_keys(config('ticketing.service_kinds')))], 'contract_ref' => ['nullable', 'string', 'max:255'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'], 'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'], 'scope' => ['nullable', 'string', 'max:5000'], 'exclusions' => ['nullable', 'string', 'max:5000'],
            'approver' => ['nullable', 'string', 'max:255'], 'sla_policy_id' => ['nullable', 'integer', Rule::exists('sla_policies', 'id')->whereNotNull('approved_at')->where('is_active', true)], 'is_active' => ['boolean'],
        ]);
        $service = ! empty($data['id']) ? $website->services()->findOrFail($data['id']) : $website->services()->make();
        $service->fill(['is_active' => ! empty($data['is_active'])] + array_diff_key($data, ['id' => 1]))->save();
        Audit::changes('service_saved', $service);

        return $this->done($request, ['message' => 'Đã lưu dịch vụ.']);
    }

    public function saveAccess(Request $request, Website $website)
    {
        $this->check($request, $website, true);
        if ($request->integer('revoke_id')) {
            $grant = $website->accessGrants()->findOrFail($request->integer('revoke_id'));
            $grant->update(['revoked_at' => $grant->revoked_at ?? now()]);
            Audit::changes('access_revoked', $grant);

            return $this->done($request, ['message' => 'Đã ghi thu hồi quyền.']);
        }
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(config('ticketing.access_kinds')))], 'scope' => ['required', 'string', 'max:500'], 'granted_by_party' => ['nullable', 'string', 'max:255'],
            'vault_reference' => ['nullable', 'string', 'max:255'], 'expires_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        [$data, $masked] = SecretScrubber::scrubArray($data);
        $grant = $website->accessGrants()->create($data + ['created_by' => $request->user()->id]);
        Audit::changes('access_saved', $grant);

        return $this->done($request, ['message' => 'Đã lưu quyền truy cập.', 'warning' => $masked ? 'Đã che phần nghi là mật khẩu. Chỉ lưu mã tham chiếu kho bí mật.' : null]);
    }

    public function saveSnapshot(Request $request, Website $website)
    {
        $this->check($request, $website, true);
        $data = $request->validate(['checked_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.vn(now(), 'Y-m-d')], 'versions' => ['required', 'string', 'max:5000'], 'source' => ['required', 'string', 'max:500']]);
        [$data] = SecretScrubber::scrubArray($data);
        $website->snapshots()->create($data + ['created_by' => $request->user()->id]);
        if (! $website->last_checked_on || $data['checked_on'] >= $website->last_checked_on->format('Y-m-d')) {
            $website->update(['last_checked_on' => $data['checked_on'], 'verification_source' => $data['source']]);
        }

        return $this->done($request, ['message' => 'Đã lưu kết quả kiểm tra.']);
    }

    /** Đổi chủ: lưu trữ hồ sơ cũ, mở hồ sơ mới để khách mới không thấy lịch sử của khách cũ. */
    public function transfer(Request $request, Website $website)
    {
        $this->check($request, $website, true);
        $data = $request->validate(['customer_id' => ['required', 'integer', 'exists:customers,id', Rule::notIn([$website->customer_id])], 'reason' => ['required', 'string', 'max:500'], 'confirmed' => ['accepted']]);
        abort_unless($request->user()->canSeeCustomer((int) $data['customer_id']), 404);
        if ($website->tickets()->open()->exists()) {
            throw new BusinessException('Website còn ticket đang mở. Hãy đóng hoặc hủy trước khi chuyển chủ sở hữu.');
        }
        $new = DB::transaction(function () use ($website, $data) {
            $domains = $website->domains()->whereNull('released_at')->get();
            $website->domains()->whereNull('released_at')->update(['released_at' => now()]);
            $website->update(['archived_at' => now()]);
            $new = Website::create($website->only(['name', 'platform', 'languages', 'production_url', 'staging_url', 'default_team_id']) + ['customer_id' => $data['customer_id'], 'previous_website_id' => $website->id]);
            foreach ($domains as $domain) {
                $new->domains()->create($domain->only(['domain', 'kind']));
            }
            Audit::log('website_transferred', $new, ['from_website' => $website->id, 'reason' => $data['reason']]);

            return $new;
        });

        return $this->done($request, ['message' => 'Đã chuyển chủ sở hữu. Hồ sơ cũ được lưu trữ.'], route('websites.show', $new));
    }

    /** @return array{0: array, 1: list<array{domain: string, kind: string}>} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'platform' => ['nullable', 'string', 'max:60'], 'languages' => ['nullable', 'string', 'max:255'],
            'primary_domain' => ['required', 'string', 'max:255'], 'aliases' => ['nullable', 'string', 'max:2000'],
            'production_url' => ['nullable', 'string', 'max:500', new SafeUrl], 'staging_url' => ['nullable', 'string', 'max:500', new SafeUrl],
            'developer' => ['nullable', 'string', 'max:255'], 'dns_provider' => ['nullable', 'string', 'max:255'], 'hosting_provider' => ['nullable', 'string', 'max:255'], 'server' => ['nullable', 'string', 'max:255'],
            'default_team_id' => ['nullable', 'integer', 'exists:teams,id'], 'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        [$data] = SecretScrubber::scrubArray($data);
        $domains = [['domain' => WebsiteDomain::normalize($data['primary_domain']), 'kind' => 'primary']];
        foreach (array_filter(preg_split('/[\s,;]+/', $data['aliases'] ?? '')) as $alias) {
            $domains[] = ['domain' => WebsiteDomain::normalize($alias), 'kind' => 'alias'];
        }
        $domains = collect($domains)->unique('domain')->values()->all();
        foreach ($domains as $row) {
            if (! WebsiteDomain::isValid($row['domain'])) {
                throw new BusinessException("Tên miền “{$row['domain']}” không hợp lệ.");
            }
        }

        return [array_diff_key($data, ['primary_domain' => 1, 'aliases' => 1]), $domains];
    }

    private function syncDomains(Website $website, array $domains): void
    {
        $names = array_column($domains, 'domain');
        if ($taken = WebsiteDomain::whereNull('released_at')->whereIn('domain', $names)->where('website_id', '<>', $website->id)->value('domain')) {
            throw new BusinessException("Tên miền $taken đang thuộc một hồ sơ website khác.");
        }
        $website->domains()->whereNull('released_at')->whereNotIn('domain', $names)->update(['released_at' => now()]);
        foreach ($domains as $row) {
            $website->domains()->updateOrCreate(['domain' => $row['domain'], 'released_at' => null], ['kind' => $row['kind']]);
        }
    }

    private function check(Request $request, Website $website, bool $write = false): void
    {
        abort_unless($request->user()->canSeeCustomer($website->customer_id), 404);
        if ($write && $website->archived_at) {
            throw BusinessException::conflict('Đây là hồ sơ lưu trữ của chủ cũ, không sửa được.');
        }
    }
}
