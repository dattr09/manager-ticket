<x-layout :title="$ticket->customer->name.', ý '.$ticket->number">
    <a href="{{ route('customers.show', $ticket->customer) }}">{{ $ticket->customer->name }}</a>
    <div class="page-head mt-2"><h1>Ý {{ $ticket->number }}: {{ $ticket->title(90) }}</h1><x-st :status="$ticket->status" /></div>
    @if($ticket->status === 'dev_done')<p class="notice">{{ $ticket->dev_done_by ?: 'Dev' }} báo xong lúc {{ vn($ticket->dev_done_at) }}. <a href="{{ route('replies') }}">Phản hồi khách</a></p>@endif
    <div class="split">
        <form method="post" action="{{ route('tickets.update', $ticket) }}" enctype="multipart/form-data" data-ajax autocomplete="off" class="sheet">
            @csrf @method('PATCH')
            <input type="hidden" name="version" value="{{ $ticket->updated_at->timestamp }}">
            <div class="in row gy-3">@include('tickets._fields')@include('tickets._more')</div>
            <footer class="in border-top"><button class="btn btn-primary">Lưu yêu cầu</button></footer>
        </form>
        <div class="stack">
            <section class="sheet"><header><h2>Ảnh, tệp</h2></header>
                <div class="in" data-gallery>
                @forelse($ticket->files as $file)
                    <div class="file">
                        <a href="{{ route('files.show', $file) }}" target="_blank" @if($file->isImage()) data-zoom="{{ $file->original_name }}" @endif>@if($file->isImage())<img src="{{ route('files.show', $file) }}" alt="{{ $file->original_name }}" loading="lazy">@else{{ $file->original_name }}@endif</a>
                        <form method="post" action="{{ route('files.destroy', $file) }}" data-ajax data-confirm="Xóa tệp {{ $file->original_name }}? Không khôi phục được.">@csrf @method('DELETE')<button class="btn btn-sm btn-link">Xóa tệp</button></form>
                    </div>
                @empty<p class="mb-0 text-secondary">Chưa có tệp nào.</p>@endforelse
                </div></section>
            <section class="sheet"><header><h2>Lịch sử</h2></header>
                <div class="rows">@foreach($ticket->logs->sortByDesc('id') as $log)<div class="small"><div class="wrap">{{ $log->body }}</div><span class="text-secondary num">{{ vn($log->created_at) }} · {{ $log->author() }}</span></div>@endforeach</div></section>
        </div>
    </div>
</x-layout>
