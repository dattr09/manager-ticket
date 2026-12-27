@props(['ticket'])
{{-- Chọn là lưu ngay --}}
<form method="post" action="{{ route('tickets.status', $ticket) }}" data-ajax autocomplete="off">
    @csrf
    <select class="form-select form-select-sm status-pick st-{{ config("ticketing.status_tones.{$ticket->status}") }}" name="status" data-autosubmit aria-label="Trạng thái {{ $ticket->customer->name }}, ý {{ $ticket->number }}">
        @foreach(config('ticketing.statuses') as $key => $name)<option value="{{ $key }}" @selected($key === $ticket->status)>{{ $name }}</option>@endforeach
    </select>
    <noscript><button class="btn btn-sm btn-outline-secondary mt-1">Lưu</button></noscript>
</form>
