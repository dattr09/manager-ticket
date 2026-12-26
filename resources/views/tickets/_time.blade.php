@php($logs = $ticket->workLogs->sortByDesc('started_at'))
<div class="p-3 d-flex flex-wrap gap-3 justify-content-between align-items-center border-bottom">
    <div>Tổng công <strong class="num">{{ hms((int) $logs->whereNull('voided_at')->sum('seconds')) }}</strong> · Ước lượng <span class="num">{{ hms($ticket->items->sum('estimate_seconds') ?: null) }}</span> · Được duyệt tính phí <span class="num">{{ hms((int) $logs->whereNull('voided_at')->sum('billable_seconds')) }}</span></div>
    <div class="d-flex gap-2">@if($can('timer'))<button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#m-timer">Bấm giờ</button>@endif @if($can('work-logs'))<button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#m-work-logs">Nhập bù</button>@endif</div>
</div>
<div class="rows">
@forelse($logs as $log)
    <div @class(['text-secondary text-decoration-line-through' => $log->voided_at])><div class="d-flex flex-wrap justify-content-between gap-2"><span class="wrap"><strong>{{ $log->user->name }}</strong> · {{ label('work_kinds', $log->kind) }}{{ $log->item ? " · mục {$log->item->position}" : '' }}</span><span class="num">{{ vn($log->started_at, 'H:i') }}–{{ $log->ended_at ? vn($log->ended_at, 'H:i d/m') : 'đang chạy' }} · {{ hms($log->seconds) }}</span></div>
        <div class="wrap">{{ $log->description }}{{ $log->manual_reason ? " (nhập bù: {$log->manual_reason})" : '' }}</div>
        @if($log->billable_seconds !== null)<small>Tính phí {{ hms($log->billable_seconds) }}</small>@endif
        @if($me->allows('worklogs.approve') && $log->ended_at && ! $log->voided_at)<form method="post" action="{{ route('work-logs.billable', $log) }}" data-ajax class="d-flex gap-2 align-items-center mt-1">@csrf<input class="form-control form-control-sm w-auto" type="number" min="0" max="{{ (int) ceil($log->seconds / 60) }}" name="minutes" value="{{ intdiv($log->billable_seconds ?? $log->seconds, 60) }}" aria-label="Số phút tính phí"><button class="btn btn-sm btn-outline-secondary">Duyệt phút tính phí</button></form>@endif
    </div>
@empty<div>Chưa có giờ công.</div>@endforelse
</div>
