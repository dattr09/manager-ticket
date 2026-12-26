<x-layout title="Thông báo">
    <div class="page-head"><h1>Thông báo</h1><form method="post" action="{{ route('notifications.read-all') }}">@csrf<button class="btn btn-outline-secondary">Đánh dấu đã xem tất cả</button></form></div>
    <section class="sheet rows">
        @forelse($notifications as $n)
            <div><a href="{{ route('notifications.open', $n) }}" @class(['text-reset', 'fw-semibold' => ! $n->read_at])>{{ $n->title }}</a> @unless($n->read_at)<span class="st st-new">Mới</span>@endunless
                <div class="text-secondary small wrap">{{ $n->body }}</div><time class="text-secondary small num">{{ vn($n->created_at) }}</time></div>
        @empty<div>Chưa có thông báo.</div>@endforelse
    </section>
    <div class="mt-3">{{ $notifications->links() }}</div>
</x-layout>
