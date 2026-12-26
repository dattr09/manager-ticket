<x-layout title="Hộp thư">
    <div class="page-head"><h1>Hộp thư</h1><a class="btn btn-primary" href="{{ route('inbox.create') }}">Ghi nhận thư đến</a></div>
    <nav class="views" aria-label="Phân loại thư">@foreach($tabs as $k => $n)<a href="{{ route('inbox.index', ['tab' => $k]) }}" @if($k === $tab) aria-current="true" @endif>{{ $n }}@if(! empty($counts[$k])) ({{ $counts[$k] }})@endif</a>@endforeach</nav>
    <section class="sheet rows">
    @forelse($messages as $m)
        <div class="d-flex flex-wrap justify-content-between gap-2"><div class="wrap flex-grow-1"><a class="fw-semibold text-reset" href="{{ $m->direction === 'in' ? route('inbox.show', $m) : route('messages.show', [$m->tickets->first(), $m]) }}">{{ $m->subject }}</a>
            <div class="text-secondary small">{{ $m->direction === 'in' ? trim("{$m->from_name} {$m->from_email}") : 'Tới '.implode(', ', $m->to ?? []) }} · {{ $m->website?->domain ?? 'Chưa rõ website' }}@if($m->is_auto) · Thư tự động @endif</div>
            @if($m->review_note)<div class="small wrap">{{ $m->review_note }}</div>@endif @if($m->last_error)<div class="small late wrap">{{ $m->last_error }}</div>@endif @foreach($m->tickets as $t)<a class="small me-2" href="{{ route('tickets.show', $t) }}">{{ $t->code }}</a>@endforeach</div>
            <div class="text-md-end small num">@if($m->direction === 'in')Nhận {{ vn($m->received_at) }}<br>@if($m->remind_at)<span @class(['late' => $m->remind_at->isPast()])>Nhắc {{ vn($m->remind_at, 'H:i d/m') }}</span> · {{ $m->holder?->name }}@endif @else<span class="st st-bad">{{ label('message_states', $m->state) }}</span>@endif</div></div>
    @empty<div>Không có thư nào ở mục này.</div>@endforelse
    </section><div class="mt-3">{{ $messages->links() }}</div>
</x-layout>
