<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\CustomerAccess;
use App\Models\SlaPolicy;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WebsiteDomain;
use App\Services\Audit;
use App\Support\SecretScrubber;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $ids = $request->user()->customerIds();
        $q = trim((string) $request->query('q'));
        $like = '%'.addcslashes($q, '%_\\').'%';

        return view('customers.index', [
            'q' => $q, 'owners' => $this->owners(),
            'customers' => Customer::with(['websites' => fn ($w) => $w->whereNull('archived_at')->with('domains'), 'supportOwner'])->when($ids !== null, fn ($c) => $c->whereIn('id', $ids))
                ->when($q !== '', fn ($c) => $c->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('code', 'like', $like)
                    ->orWhereHas('contacts', fn ($x) => $x->where('email', 'like', $like))->orWhereHas('websites.domains', fn ($x) => $x->where('domain', 'like', '%'.addcslashes(WebsiteDomain::normalize($q), '%_\\').'%'))))
                ->orderBy('name')->paginate(25)->withQueryString(),
        ]);
    }

    public function show(Request $request, Customer $customer)
    {
        $this->check($request, $customer);

        return view('customers.show', [
            'customer' => $customer->load(['websites.domains', 'contacts', 'supportOwner', 'slaPolicy']), 'owners' => $this->owners(),
            'policies' => SlaPolicy::where('is_active', true)->whereNotNull('approved_at')->get(), 'teams' => Team::where('is_active', true)->get(),
            'tickets' => Ticket::visibleTo($request->user())->where('customer_id', $customer->id)->with('website.domains')->latest('id')->limit(15)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, null);
        $customer = Customer::create($data);
        // Người tạo cần thấy khách vừa tạo để nhập tiếp website và liên hệ.
        foreach (array_unique(array_filter([$request->user()->id, $customer->support_owner_id])) as $userId) {
            CustomerAccess::firstOrCreate(['user_id' => $userId, 'customer_id' => $customer->id], ['granted_by' => $request->user()->id]);
        }
        Audit::changes('customer_saved', $customer);

        return $this->done($request, ['message' => 'Đã tạo khách hàng.'], route('customers.show', $customer), 201);
    }

    public function update(Request $request, Customer $customer)
    {
        $this->check($request, $customer);
        $customer->update($this->validated($request, $customer));
        Audit::changes('customer_saved', $customer);

        return $this->done($request, ['message' => 'Đã lưu khách hàng.']);
    }

    public function saveContact(Request $request, Customer $customer)
    {
        $this->check($request, $customer);
        $contact = $request->integer('id') ? $customer->contacts()->findOrFail($request->integer('id')) : new Contact(['customer_id' => $customer->id]);
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'], 'salutation' => ['nullable', 'string', 'max:60'], 'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('contacts')->where('customer_id', $customer->id)->ignore($contact->id)],
            'is_technical' => ['boolean'], 'is_billing_approver' => ['boolean'], 'is_partner' => ['boolean'], 'verified' => ['boolean'], 'is_active' => ['boolean'],
        ]);
        $contact->fill([
            'name' => $data['name'] ?? null, 'salutation' => $data['salutation'] ?? null, 'phone' => $data['phone'] ?? null, 'email' => $data['email'],
            'is_technical' => ! empty($data['is_technical']), 'is_billing_approver' => ! empty($data['is_billing_approver']), 'is_partner' => ! empty($data['is_partner']), 'is_active' => ! empty($data['is_active']),
        ]);
        $contact->verified_at = ! empty($data['verified']) ? ($contact->isDirty('email') ? now() : ($contact->verified_at ?? now())) : null;
        $contact->save();
        Audit::changes('contact_saved', $contact);

        return $this->done($request, ['message' => 'Đã lưu liên hệ.']);
    }

    private function validated(Request $request, ?Customer $customer): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'alpha_dash:ascii', Rule::unique('customers')->ignore($customer?->id)],
            'name' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'support_owner_id' => ['nullable', 'integer', Rule::in($this->owners()->pluck('id'))],
            'sla_policy_id' => ['nullable', 'integer', Rule::exists('sla_policies', 'id')->whereNotNull('approved_at')->where('is_active', true)],
            'is_active' => ['boolean'],
        ]);

        return ['notes' => SecretScrubber::scrub((string) ($data['notes'] ?? ''))[0] ?: null] + $data;
    }

    private function check(Request $request, Customer $customer): void
    {
        abort_unless($request->user()->canSeeCustomer($customer->id), 404);
    }

    private function owners()
    {
        return User::active()->withPermission('tickets.reply')->orderBy('name')->get(['id', 'name']);
    }
}
