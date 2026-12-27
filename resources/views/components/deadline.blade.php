@props(['ticket'])
@if($ticket->deadline)<span @class(['num text-nowrap', 'late' => $ticket->isLate()])>{{ $ticket->deadline->format('d/m/Y') }}@if($ticket->isLate()) <span class="d-block small">Quá hạn</span>@endif</span>@else<span class="text-secondary">—</span>@endif
