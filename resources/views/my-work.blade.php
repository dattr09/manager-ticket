<x-layout title="Việc của tôi">
    <div class="page-head"><h1>Việc của tôi</h1><span class="text-secondary">Giờ công hôm nay: <strong class="num">{{ hms((int) $todaySeconds) }}</strong></span></div>
    @if($timer)
        <div class="sheet p-3 mb-3 d-flex flex-wrap gap-3 align-items-center justify-content-between">
            <div class="wrap">Đang bấm giờ <a href="{{ route('tickets.show', $timer->ticket) }}">{{ $timer->ticket->code }}</a> · {{ label('work_kinds', $timer->kind) }} · <strong class="num" data-since="{{ $timer->started_at->timestamp }}"></strong></div>
            <form method="post" action="{{ route('work-logs.stop', $timer) }}" class="d-flex flex-wrap gap-2" data-ajax>@csrf<input class="form-control w-auto" type="text" name="description" placeholder="Đã làm gì" aria-label="Đã làm gì"><button class="btn btn-primary">Dừng giờ</button></form>
        </div>
    @endif
    <div class="stack">
    @foreach($groups as $name => $tickets)
        @if($tickets->isNotEmpty())
        <section class="sheet"><header><h2>{{ $name }}</h2><span class="num text-secondary">{{ $tickets->count() }}</span></header><x-ticket-table :tickets="$tickets" /></section>
        @endif
    @endforeach
    @if(collect($groups)->every->isEmpty())<section class="sheet p-4">Bạn chưa có việc nào đang mở. Việc mới được giao sẽ hiện ở đây và trong Thông báo.</section>@endif
    </div>
</x-layout>
