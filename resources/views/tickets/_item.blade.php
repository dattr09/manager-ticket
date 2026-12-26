@php($run = $item->currentRun())
<div>
    <div class="d-flex flex-wrap justify-content-between gap-2">
        <strong class="wrap">{{ $item->position }}. {{ $item->title }}@if($item->source_no) <span class="fw-normal text-secondary">(số {{ $item->source_no }} của khách)</span>@endif</strong>
        <span><span class="st st-{{ ['passed' => 'done', 'failed' => 'bad', 'testing' => 'check', 'doing' => 'active', 'waiting' => 'wait', 'withdrawn' => 'off'][$item->status] ?? 'new' }}">{{ label('item_statuses', $item->status) }}</span>
            @unless($item->is_required)<span class="st">Tùy chọn</span>@endunless
            @if($item->requires_approval)<span class="st {{ \App\Actions\Tickets\CreateApproval::isApproved($item) ? 'st-done' : 'st-wait' }}">{{ \App\Actions\Tickets\CreateApproval::isApproved($item) ? 'Đã duyệt' : 'Cần duyệt' }}</span>@endif</span>
    </div>
    @if($item->acceptance_criteria)<div class="text-secondary mt-1 wrap">Đạt khi: {{ $item->acceptance_criteria }}</div>@endif
    @if($item->note)<div class="prose mt-1">{{ $item->note }}</div>@endif
    @if($item->client_result)<div class="mt-1 wrap">Kết quả gửi khách: {{ $item->client_result }}</div>@endif
    @if($item->status !== 'passed' && $item->testRuns->isNotEmpty() && ! $run)<div class="small mt-1">Có bản sửa mới, kết quả kiểm trước đó không còn hiệu lực.</div>@endif
    @if($item->checklist->isNotEmpty())
    <details class="mt-2" @if(in_array($status, ['ACCEPTED', 'IN_PROGRESS'])) open @endif><summary>Checklist {{ $item->checklist->filter->isSettled()->count() }}/{{ $item->checklist->count() }}</summary>
        @foreach($item->checklist as $step)
        <div @class(['check', 'done' => $step->isSettled()])>
            <span class="wrap">{{ $step->label }}@if($step->done_at)<br><small>Xong bởi {{ $step->doer?->name }}, {{ vn($step->done_at, 'H:i d/m') }}{{ $step->result ? " · {$step->result}" : '' }}</small>@elseif($step->na_reason)<br><small>Không áp dụng: {{ $step->na_reason }}{{ $step->na_approved_by ? ' (đã duyệt)' : ' (chờ duyệt)' }}</small>@endif</span>
            @if($can('checklist') && $item->status !== 'withdrawn')
            <form method="post" action="{{ route('tickets.run', [$ticket, 'checklist']) }}" data-ajax class="text-nowrap">@csrf<input type="hidden" name="checklist_id" value="{{ $step->id }}">
                @if($step->isSettled())<button class="btn btn-sm btn-outline-secondary" name="operation" value="undo">Bỏ</button>
                @else<button class="btn btn-sm btn-outline-secondary" name="operation" value="done">Xong</button>
                    @if($step->na_reason && $me->allows('tickets.assign'))<button class="btn btn-sm btn-outline-secondary" name="operation" value="approve_na">Duyệt</button>@endif
                @endif</form>
            @endif
        </div>
        @endforeach
    </details>
    @endif
    @if($item->status !== 'withdrawn' && ($can('item') || $can('withdraw-item') || $can('checklist')))
    <div class="d-flex flex-wrap gap-3 mt-2 small">
        @if($can('item'))<a href="#" role="button" data-bs-toggle="modal" data-bs-target="#item-{{ $item->id }}">Sửa hạng mục</a>@endif
        @if($can('checklist'))<a href="#" role="button" data-bs-toggle="modal" data-bs-target="#check-{{ $item->id }}">Thêm bước hoặc ghi không áp dụng</a>@endif
        @if($can('withdraw-item') && $ticket->items->where('status', '<>', 'withdrawn')->count() > 1)<a href="#" role="button" data-bs-toggle="modal" data-bs-target="#withdraw-{{ $item->id }}">Rút khỏi phạm vi</a>@endif
    </div>
    @endif
</div>
