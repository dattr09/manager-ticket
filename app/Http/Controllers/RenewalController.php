<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Renewal;
use App\Services\Audit;
use App\Services\RenewalReminder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RenewalController extends Controller
{
    public function index(Request $request, RenewalReminder $reminder)
    {
        $filter = $request->validate(['kind' => ['nullable', Rule::in(array_keys(config('ticketing.renewal_kinds')))]]);

        return view('renewals.index', [
            'kind' => $filter['kind'] ?? null, 'recipients' => $reminder->recipients(),
            'renewals' => Renewal::tracked()->with('customer')->when($filter['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))->orderBy('expires_on')->orderBy('id')->get(),
        ]);
    }

    public function edit(Request $request, ?Renewal $renewal = null)
    {
        $renewal ??= new Renewal(['kind' => 'domain', 'cycle_months' => 12, 'customer_id' => $request->integer('customer') ?: null]);

        return view('renewals.edit', ['renewal' => $renewal, 'customers' => Customer::where('is_active', true)->orWhere('id', $renewal->customer_id)->orderBy('name')->pluck('name', 'id')]);
    }

    public function save(Request $request, ?Renewal $renewal = null)
    {
        $renewal ??= new Renewal;
        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'], 'kind' => ['required', Rule::in(array_keys(config('ticketing.renewal_kinds')))], 'label' => ['nullable', 'string', 'max:255'],
            'expires_on' => ['required', 'date_format:Y-m-d'], 'cycle_months' => ['nullable', Rule::in(array_keys(config('ticketing.renewal_cycles')))],
            'remind_days' => ['required', 'integer', 'min:1', 'max:180'], 'note' => ['nullable', 'string', 'max:500'], 'is_active' => ['boolean'],
        ]);
        $renewal->fill($data)->save();
        Audit::changes('renewal_saved', $renewal);

        return $this->done($request, ['message' => 'Đã lưu hạn '.label('renewal_kinds', $renewal->kind).'.'], route('renewals.index'));
    }

    /** Đã gia hạn hoặc đã bảo trì xong: chuyển sang ngày kế tiếp. */
    public function extend(Request $request, Renewal $renewal)
    {
        $data = $request->validate(['expires_on' => ['required', 'date_format:Y-m-d', 'after:'.$renewal->expires_on->format('Y-m-d')]]);
        $renewal->update($data);
        Audit::changes('renewal_extended', $renewal);

        return $this->done($request, ['message' => label('renewal_kinds', $renewal->kind)." của {$renewal->customer->name}: hạn mới {$renewal->expires_on->format('d/m/Y')}."]);
    }
}
