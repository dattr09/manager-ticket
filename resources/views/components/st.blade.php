@props(['status'])
<span class="st st-{{ config("ticketing.status_tones.$status") }}">{{ label('statuses', $status) }}</span>
