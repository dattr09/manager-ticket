@props(['tickets'])
@foreach(array_keys(config('ticketing.statuses')) as $status)@if($count = $tickets->where('status', $status)->count())<span class="st st-{{ config("ticketing.status_tones.$status") }}">{{ $tickets->count() > 1 ? $count.' ' : '' }}{{ label('statuses', $status) }}</span>@endif @endforeach
