@if($can('attachments'))
<form method="post" action="{{ route('tickets.run', [$ticket, 'attachments']) }}" enctype="multipart/form-data" data-ajax class="p-3 row g-2 align-items-end border-bottom">@csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::ulid() }}">
    <x-f col="col-md-6" name="files" label="Tải tệp lên" type="file" required /><x-f col="col-md-4" name="scope" label="Phạm vi" type="select" value="internal" :options="['internal' => 'Chỉ nội bộ'] + ($me->allows('tickets.reply') ? ['customer' => 'Gửi khách được', 'partner' => 'Gửi đối tác được'] : [])" /><div class="col-md-2"><button class="btn btn-outline-secondary w-100">Tải lên</button></div></form>
@endif
<div class="rows">
@forelse($ticket->attachments->sortByDesc('id') as $f)
    <div class="d-flex flex-wrap justify-content-between gap-2 align-items-center"><div class="wrap">@if($f->scan_state === 'clean')<a href="{{ route('attachments.download', $f) }}">{{ $f->original_name }}</a>@else{{ $f->original_name }} <span class="st {{ $f->scan_state === 'blocked' ? 'st-bad' : 'st-wait' }}">{{ $f->scan_state === 'blocked' ? 'Bị chặn' : 'Đang kiểm tra' }}</span>@endif
        <div class="text-secondary small num">{{ number_format($f->size / 1024, 0, ',', '.') }} KB · {{ $f->uploader->name }} · {{ vn($f->created_at) }}</div></div>
        @if($me->allows('tickets.reply'))<form method="post" action="{{ route('attachments.scope', $f) }}" data-ajax class="d-flex gap-2">@csrf<select class="form-select form-select-sm" name="scope" aria-label="Phạm vi của {{ $f->original_name }}">@foreach(['internal' => 'Chỉ nội bộ', 'customer' => 'Gửi khách được', 'partner' => 'Gửi đối tác được'] as $k => $v)<option value="{{ $k }}" @selected($f->scope === $k)>{{ $v }}</option>@endforeach</select><button class="btn btn-sm btn-outline-secondary">Đổi</button></form>@else<span class="st">{{ $f->scope === 'internal' ? 'Chỉ nội bộ' : 'Gửi ra ngoài được' }}</span>@endif</div>
@empty<div>Chưa có tệp.</div>@endforelse
</div>
