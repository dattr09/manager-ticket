@props(['ticket'])
@if($ticket->status->isOpen() && ($due = $ticket->nearestDue()))
    <span @class(['num', 'late' => $due->isPast()])>{{ vn($due, $due->isToday() ? 'H:i' : 'H:i d/m') }}{{ $due->isPast() ? ' · quá hạn' : '' }}</span>
    @if($ticket->next_action)<div class="text-secondary small">{{ $ticket->next_action }}</div>@endif
@else
    <span class="text-secondary">—</span>
@endif
