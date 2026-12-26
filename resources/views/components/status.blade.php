@props(['ticket'])
<span class="st st-{{ $ticket->status->tone() }}">{{ $ticket->status->label() }}</span>
