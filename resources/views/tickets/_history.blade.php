<div class="rows">
@foreach($ticket->assignments->sortByDesc('id') as $a)
    <div><strong>{{ $a->team->name }} / {{ $a->assignee->name }}</strong> <span class="text-secondary">vòng {{ $a->cycle_no }}</span><div class="text-secondary small num">Giao {{ vn($a->assigned_at) }} · Nhận {{ vn($a->accepted_at) }} · Kết thúc {{ vn($a->ended_at) }}</div>@if($a->end_reason)<div class="wrap">{{ $a->end_reason }}</div>@endif</div>
@endforeach
@foreach($ticket->waitingPeriods->sortByDesc('id') as $w)
    <div><strong>{{ label('waiting_reasons', $w->reason) }}: {{ $w->waiting_for }}</strong><div class="text-secondary small num">{{ vn($w->started_at) }} đến {{ vn($w->ended_at, empty: 'nay') }}{{ $w->external_ref ? " · Mã {$w->external_ref}" : '' }}</div><div class="wrap">{{ $w->evidence }}</div></div>
@endforeach
@foreach($ticket->cycles->sortByDesc('cycle_no') as $c)
    <div><strong>Vòng {{ $c->cycle_no }}</strong>: {{ $c->open_reason }}<div class="text-secondary small num">Mở {{ vn($c->opened_at) }} · Gửi kết quả {{ vn($c->resolved_at) }} · Đóng {{ vn($c->closed_at) }}</div>@if($c->summary)<div class="prose">{{ $c->summary }}</div>@endif @if($c->close_evidence)<div class="wrap">Căn cứ: {{ $c->close_evidence }}</div>@endif</div>
@endforeach
</div>
