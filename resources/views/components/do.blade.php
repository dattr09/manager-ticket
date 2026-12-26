@props(['ticket', 'action', 'confirm' => null])
{{-- Nút chạy lệnh ngay, không cần nhập thêm --}}
<form method="post" action="{{ route('tickets.run', [$ticket, $action]) }}" data-ajax class="d-inline" @if($confirm) data-confirm="{{ $confirm }}" @endif>
    @csrf
    <input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::ulid() }}">
    <input type="hidden" name="expected_version" value="{{ $ticket->version }}">
    {{ $slot }}
</form>
