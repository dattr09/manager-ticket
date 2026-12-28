<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\User;
use App\Rules\SafeUrl;
use App\Services\Audit;
use App\Services\DevAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $like = '%'.addcslashes($q, '%_\\').'%';

        return view('customers.index', [
            'q' => $q,
            'customers' => Customer::withCount(['tickets as open_count' => fn ($t) => $t->open()])->with(['renewals' => fn ($r) => $r->where('is_active', true)->orderBy('expires_on')])
                ->when($q !== '', fn ($c) => $c->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('website_url', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like)))
                ->orderByDesc('is_active')->orderBy('name')->paginate(50)->withQueryString(),
        ]);
    }

    public function show(Request $request, Customer $customer, DevAccess $access)
    {
        $all = $request->boolean('all');

        return view('customers.show', [
            'customer' => $customer->load(['renewals' => fn ($r) => $r->orderByDesc('is_active')->orderBy('expires_on')]), 'all' => $all,
            'withoutAccount' => $access->missing($customer->devNames(), User::active()->pluck('name')),
            'tickets' => $customer->tickets()->with('group')->withCount('files')->when(! $all, fn ($q) => $q->open())->orderBy('number')->get(),
            'hidden' => $all ? 0 : $customer->tickets()->whereNotIn('status', config('ticketing.open_statuses'))->count(),
        ]);
    }

    /** Nhận ra khách khi dán link hoặc gõ tên lúc thêm yêu cầu. */
    public function lookup(Request $request, DevAccess $access)
    {
        $input = $request->validate(['q' => ['required', 'string', 'max:1000']])['q'];
        $customer = Customer::locate($input);

        return response()->json([
            'domain' => Customer::domainOf($input),
            'customer' => $customer ? ['name' => $customer->name, 'website' => $customer->website_url, 'pm' => $customer->pm, 'account' => $customer->account_manager, 'devs' => $access->assignable($customer), 'url' => route('customers.edit', $customer)] : null,
        ]);
    }

    public function edit(Request $request, DevAccess $access, ?Customer $customer = null)
    {
        if (! $customer) {
            $domain = Customer::domainOf($request->query('website'));
            $customer = new Customer(['website_url' => $domain ? "https://$domain" : null, 'name' => mb_substr((string) $request->query('name'), 0, 191)]);
        }

        return view('customers.edit', ['customer' => $customer, 'accounts' => $access->accountNames(), 'devs' => $this->devChoices($customer, $access), 'forTicket' => ! $customer->exists && $request->boolean('ticket')]);
    }

    public function save(Request $request, DevAccess $access, ?Customer $customer = null)
    {
        $customer ??= new Customer;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'], 'website_url' => ['nullable', 'string', 'max:500', new SafeUrl], 'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:60'], 'email' => ['nullable', 'email', 'max:255'], 'notes' => ['nullable', 'string', 'max:5000'], 'is_active' => ['boolean'],
            'pm' => ['nullable', 'string', 'max:100'], 'account_manager' => ['nullable', 'string', 'max:100'], 'devs' => ['nullable', 'array'], 'devs.*' => ['nullable', 'string', Rule::in($this->devChoices($customer, $access))],
        ] + ($customer->exists ? [] : ['accounts' => ['nullable', 'string', 'max:20000']]));
        $same = Customer::named($data['name']);
        if ($same && $same->id !== $customer->id) {
            throw ValidationException::withMessages(['name' => 'Đã có khách tên này.']);
        }
        if (! empty($data['website_url']) && ($owner = $customer->sameWebsite($data['website_url']))) {
            throw ValidationException::withMessages(['website_url' => "Website này đang thuộc khách {$owner->name}."]);
        }
        if (isset($data['devs'])) {
            $data['devs'] = implode(', ', array_unique(array_filter($data['devs']))) ?: null;
            if (mb_strlen((string) $data['devs']) > 500) {
                throw ValidationException::withMessages(['devs' => 'Chọn quá nhiều dev cho một khách.']);
            }
        }
        $customer->fill(['name' => trim($data['name'])] + $data);
        $customer->save();
        Audit::changes('customer_saved', $customer);

        return $this->done($request, ['message' => 'Đã lưu khách hàng.'], $request->boolean('ticket') ? route('tickets.create', ['customer' => $customer->id]) : route('customers.show', $customer));
    }

    /** Chọn từ tài khoản dev. Tên cũ chưa có tài khoản vẫn giữ được, nhưng không thêm mới được. @return list<string> */
    private function devChoices(Customer $customer, DevAccess $access): array
    {
        return array_merge($customer->devNames(), $access->missing($access->accountNames(), $customer->devNames(), sort: false));
    }

    /** Tài khoản truy cập CMS, hosting. Mỗi lần xem và sửa đều được ghi nhật ký. */
    public function accounts(Customer $customer)
    {
        Audit::log('accounts_viewed', $customer);

        return view('customers.accounts', ['customer' => $customer]);
    }

    public function saveAccounts(Request $request, Customer $customer)
    {
        $data = $request->validate(['accounts' => ['nullable', 'string', 'max:20000']]);
        $customer->update($data);
        Audit::log('accounts_saved', $customer);

        return $this->done($request, ['message' => 'Đã lưu tài khoản truy cập.'], route('customers.show', $customer));
    }

    public function renewShare(Request $request, Customer $customer)
    {
        $customer->renewShare();
        $customer->save();
        Audit::log('share_link_changed', $customer);

        return $this->done($request, ['message' => 'Đã đổi link. Link cũ không mở được nữa.'], route('customers.show', $customer));
    }
}
