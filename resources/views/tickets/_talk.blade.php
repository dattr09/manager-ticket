@if($can('notes'))
<form method="post" action="{{ route('tickets.run', [$ticket, 'notes']) }}" enctype="multipart/form-data" data-ajax data-draft="{{ $ticket->code }}:note" class="p-3 d-grid gap-2 border-bottom">@csrf
    <input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::ulid() }}">
    <x-f name="body" label="Ghi chú nội bộ" type="textarea" required hint="Khách không thấy ghi chú này. Dán ảnh trực tiếp được." />
    <details><summary>Nhắc người khác hoặc đính kèm tệp</summary><div class="row g-2 mt-1">
        <div class="col-md-6"><label class="form-label" for="mentions">Nhắc</label><select class="form-select" id="mentions" name="mentions[]" multiple size="4">@foreach($people as $p)@if($p->id !== $me->id)<option value="{{ $p->id }}">{{ $p->name }}</option>@endif @endforeach</select></div>
        <x-f col="col-md-6" name="files" label="Tệp" type="file" /></div></details>
    <div><button class="btn btn-outline-secondary">Lưu ghi chú</button></div>
</form>
@endif
@php($cycle = null)
@foreach($timeline as $row)
    @if($cycle !== null && $row['cycle'] !== $cycle)<div class="line cycle">Vòng {{ $row['cycle'] }}</div>@endif
    @php($cycle = $row['cycle'])
    @php($d = $row['data'])
    @if($row['kind'] === 'event')
        <div class="line"><time>{{ vn($row['at'], 'H:i d/m') }}</time><div class="wrap"><strong>{{ $d->actor?->name ?? 'Hệ thống' }}</strong> {{ $d->actor ? \Illuminate\Support\Str::chopStart($d->summary, "{$d->actor->name} ") : $d->summary }}@if($d->to_status && $d->from_status) <span class="text-secondary">→ {{ \App\Enums\TicketStatus::from($d->to_status)->label() }}</span>@endif
            @if(! empty($d->data['reproduce']))<div class="prose text-secondary">Cách tái hiện: {{ $d->data['reproduce'] }}</div>@endif</div></div>
    @elseif($row['kind'] === 'note')
        <div class="line note"><time>{{ vn($row['at'], 'H:i d/m') }}</time><div class="wrap"><strong>{{ $d->user->name }}</strong> <span class="st st-wait">Ghi chú nội bộ</span><div class="prose">{{ $d->body }}</div>@foreach($d->attachments as $f)<a class="me-2" href="{{ route('attachments.download', $f) }}">{{ $f->original_name }}</a>@endforeach</div></div>
    @else
        <div class="line {{ $d->direction === 'in' ? 'mail-in' : 'mail-out' }}"><time>{{ vn($row['at'], 'H:i d/m') }}</time><div class="wrap">
            @if($d->direction === 'in')<strong>{{ $d->from_name ?: $d->from_email }}</strong> <span class="st st-new">Thư đến</span> {{ label('inbound_purposes', $d->pivot->purpose) }}
            @else<strong>{{ $d->creator->name }}</strong> <span class="st st-done">Thư đi</span> {{ $d->kind === 'assignment' ? 'Giao việc nội bộ' : label('outbound_kinds', $d->kind) }} tới {{ implode(', ', $d->to ?? []) }} <span class="st {{ in_array($d->state, ['failed', 'unknown', 'bounced']) ? 'st-bad' : '' }}">{{ label('message_states', $d->state) }}</span>
                <a href="{{ route('messages.show', [$ticket, $d]) }}">Xem thư</a>@endif
            <details class="mt-1"><summary class="wrap">{{ $d->subject }}</summary><div class="prose mt-1">{{ $d->body }}</div></details>
            @foreach($d->direction === 'in' ? $d->ownFiles : $d->attachments as $f)<a class="me-2" href="{{ route('attachments.download', $f) }}">{{ $f->original_name }}</a>@endforeach</div></div>
    @endif
@endforeach
