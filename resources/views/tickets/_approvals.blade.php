<div class="p-3 d-flex flex-wrap gap-2 border-bottom">@if($can('approvals'))<button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#m-approvals">Lập phiếu duyệt</button>@endif @if($can('changes'))<button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#m-changes">Ghi thay đổi, triển khai</button>@endif</div>
<div class="rows">
@foreach($ticket->approvals->sortByDesc('id') as $a)
    <div><div class="d-flex flex-wrap justify-content-between gap-2"><strong class="wrap">{{ $a->title }} · bản {{ $a->version }}</strong><span class="st {{ ['approved' => 'st-done', 'rejected' => 'st-bad', 'pending' => 'st-wait', 'superseded' => 'st-off'][$a->decision] }}">{{ ['approved' => 'Đã duyệt', 'rejected' => 'Từ chối', 'pending' => 'Chờ quyết định', 'superseded' => 'Đã có bản mới'][$a->decision] }}</span></div>
        <div class="text-secondary small">{{ label('approval_kinds', $a->kind) }}{{ $a->item ? " · mục {$a->item->position}" : '' }}{{ $a->amount !== null ? ' · '.number_format((float) $a->amount, 0, ',', '.').' '.$a->currency : '' }}{{ $a->estimate ? " · {$a->estimate}" : '' }}</div>
        <div class="prose">{{ $a->scope }}</div>
        @if($a->decided_at)<div class="wrap">{{ $a->approver_name }} ({{ $a->decided_by_party === 'customer' ? 'khách' : 'nội bộ' }}), {{ vn($a->decided_at) }}: {{ $a->evidence }}</div>@endif
        <div class="d-flex gap-3 small mt-1">@if($a->decision === 'pending' && $can('decide-approval'))<a href="#" role="button" data-bs-toggle="modal" data-bs-target="#decide-{{ $a->id }}">Ghi quyết định</a>@endif @if($a->decision !== 'superseded' && $can('approvals') && in_array($a->kind, ['cost', 'scope']))<a href="#" role="button" data-bs-toggle="modal" data-bs-target="#revise-{{ $a->id }}">Lập bản mới</a>@endif</div></div>
@endforeach
@foreach($ticket->changes->sortByDesc('id') as $c)
    <div><div class="d-flex flex-wrap justify-content-between gap-2"><strong>Triển khai {{ label('environments', $c->environment) }}{{ $c->build_ref ? " · {$c->build_ref}" : '' }}</strong><span>@if($c->risk === 'high')<span class="st st-bad">Rủi ro cao</span>@endif @if($c->rolled_back_at)<span class="st st-off">Đã hoàn tác</span>@endif</span></div>
        <div class="text-secondary small num">{{ $c->performer->name }} · {{ vn($c->deployed_at) }}{{ $c->approver ? " · Duyệt: {$c->approver}" : '' }}{{ $c->backup_ref ? " · Sao lưu: {$c->backup_ref}" : '' }}</div><div class="prose">{{ $c->summary }}</div>
        @if($c->rollback_plan)<div class="prose">Hoàn tác: {{ $c->rollback_plan }}</div>@endif @if($c->rollback_result)<div class="prose">Kết quả hoàn tác: {{ $c->rollback_result }}</div>@endif
        @if(! $c->rolled_back_at && $can('rollback-change'))<a href="#" role="button" class="small" data-bs-toggle="modal" data-bs-target="#rollback-{{ $c->id }}">Ghi hoàn tác</a>@endif</div>
@endforeach
@if($ticket->approvals->isEmpty() && $ticket->changes->isEmpty())<div>Chưa có phiếu duyệt hoặc thay đổi.</div>@endif
</div>
