@props(['ticket'])
<span class="pr pr-{{ $ticket->priority }}" title="{{ label('priorities', $ticket->priority) }}">{{ $ticket->priority }}</span>@if($ticket->is_urgent) <span class="st st-bad">Khẩn</span>@endif
