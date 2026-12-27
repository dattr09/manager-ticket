<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Rules\SafeUrl;
use App\Services\Audit;
use App\Services\DevAccess;
use Illuminate\Http\Request;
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
            'customer' => $customer->load(['renewals' => fn ($r) => $r->orderByDesc('is_active')->orderBy('expires_on')]), 'all' => $all, 'code' => $access->code(),
            'tickets' => $customer->tickets()->with('group')->withCount('files')->when(! $all, fn ($q) => $q->open())->orderBy('number')->get(),
            'hidden' => $all ? 0 : $customer->tickets()->whereNotIn('status', config('ticketing.open_statuses'))->count(),
        ]);
    }

    public function edit(?Customer $customer = null)
    {
        return view('customers.edit', ['customer' => $customer ?? new Customer]);
    }

    public function save(Request $request, ?Customer $customer = null)
    {
        $customer ??= new Customer;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'], 'website_url' => ['nullable', 'string', 'max:500', new SafeUrl], 'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:60'], 'email' => ['nullable', 'email', 'max:255'], 'notes' => ['nullable', 'string', 'max:5000'], 'is_active' => ['boolean'],
        ]);
        $same = Customer::named($data['name']);
        if ($same && $same->id !== $customer->id) {
            throw ValidationException::withMessages(['name' => 'Đã có khách tên này.']);
        }
        $customer->fill(['name' => trim($data['name'])] + $data)->save();
        Audit::changes('customer_saved', $customer);

        return $this->done($request, ['message' => 'Đã lưu khách hàng.'], route('customers.show', $customer));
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
