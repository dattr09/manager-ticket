<article class="sheet" id="y{{ $t->number }}">
    <header><h2>Ý {{ $t->number }}</h2><x-st :status="$t->status" /></header>
    <div class="in split-dev">
        <div class="wrap">
            <x-rich :text="$t->content" />
            @if($t->files->isNotEmpty())<div class="shots" data-gallery>@foreach($t->files as $file)<a href="{{ route('dev.file', [$customer->share_token, $file]) }}" target="_blank" @if($file->isImage()) data-zoom="{{ $file->original_name }}" @endif>@if($file->isImage())<img src="{{ route('dev.file', [$customer->share_token, $file]) }}" alt="{{ $file->original_name }}" loading="lazy">@else{{ $file->original_name }}@endif</a>@endforeach</div>@endif
            @if($t->support_note)<h3 class="mt-3">Support note</h3><x-rich :text="$t->support_note" />@endif
            @if($t->dev_note)<h3 class="mt-3">Kỹ thuật note</h3><x-rich :text="$t->dev_note" />@endif
        </div>
        <dl class="facts"><dt>Người làm</dt><dd>{{ $t->assignee ?: '—' }}</dd><dt>Mảng</dt><dd>{{ $t->group?->name ?? '—' }}</dd><dt>Ngày gửi</dt><dd class="num">{{ $t->received_on->format('d/m/Y') }}</dd><dt>Deadline</dt><dd><x-deadline :ticket="$t" /></dd>
            @if($t->effort)<dt>Số giờ</dt><dd>{{ $t->effort }}</dd>@endif @if($t->report_note)<dt>Lưu ý</dt><dd>{{ $t->report_note }}</dd>@endif @if($t->error_url)<dt>Link lỗi</dt><dd><x-link :url="$t->error_url" /></dd>@endif</dl>
    </div>
    @if($t->isWithDev())
        <form method="post" action="{{ route('dev.done', [$customer->share_token, $t->number]) }}" class="in border-top done-form" autocomplete="off">@csrf
            <input class="form-control" name="dev_name" required maxlength="100" value="{{ $devName ?? $t->assignee }}" placeholder="Tên của bạn" aria-label="Tên của bạn">
            <input class="form-control" name="done_note" maxlength="1000" placeholder="Ghi chú cho Support (không bắt buộc)" aria-label="Ghi chú cho Support">
            <button class="btn btn-primary">Done</button></form>
    @elseif($t->status === 'dev_done')
        <form method="post" action="{{ route('dev.undo', [$customer->share_token, $t->number]) }}" class="in border-top d-flex flex-wrap gap-2 justify-content-between align-items-center">@csrf
            <span>{{ $t->dev_done_by ?: 'Dev' }} báo xong lúc {{ vn($t->dev_done_at) }}. Support sẽ phản hồi khách.</span><button class="btn btn-sm btn-outline-secondary">Chưa xong, mở lại</button></form>
    @endif
</article>
