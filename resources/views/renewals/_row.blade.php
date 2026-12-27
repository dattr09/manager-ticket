<tr>
    <td><span class="fw-semibold">{{ label('renewal_kinds', $r->kind) }}</span><div class="small text-secondary wrap">{{ $r->label }}</div></td>
    @if($withCustomer)<td><a href="{{ route('customers.show', $r->customer) }}">{{ $r->customer->name }}</a></td>@endif
    <td class="num">{{ $r->expires_on->format('d/m/Y') }}</td>
    <td>@if($r->is_active)<span class="st st-{{ $r->tone() }}">{{ $r->dueText() }}</span>@else<span class="st st-off">Không theo dõi</span>@endif</td>
    <td class="small wrap">{{ $r->note }}</td>
    <td class="col-renew">
        @if($r->is_active)<form method="post" action="{{ route('renewals.extend', $r) }}" data-ajax class="d-flex gap-1">@csrf
            <input class="form-control form-control-sm" type="date" name="expires_on" required value="{{ $r->nextDate() }}" aria-label="Hạn mới"><button class="btn btn-sm btn-outline-secondary text-nowrap">{{ $r->kind === 'maintenance' ? 'Đã bảo trì' : 'Đã gia hạn' }}</button></form>@endif
        <a class="small" href="{{ route('renewals.edit', $r) }}">Sửa</a>
    </td>
</tr>
