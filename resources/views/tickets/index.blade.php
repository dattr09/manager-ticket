<x-layout title="Ticket">
    @php($view = $filters['view'] ?? (isset($filters['status']) ? 'all' : 'open'))
    @php($active = collect($filters)->except(['view', 'sort', 'q'])->count())
    <div class="page-head"><h1>Ticket <span class="text-secondary num fw-normal">{{ $tickets->total() }}</span></h1>
        <div class="d-flex gap-2"><button class="btn btn-outline-secondary" data-bs-toggle="offcanvas" data-bs-target="#filters">Bộ lọc{{ $active ? " ($active)" : '' }}</button>
        @if(auth()->user()->allows('tickets.create'))<a class="btn btn-primary d-md-none" href="{{ route('tickets.create') }}">Tạo ticket</a>@endif</div></div>
    <nav class="views" aria-label="Lọc nhanh">
        @foreach(\App\Services\TicketFinder::QUICK as $key => $name)<a href="{{ route('tickets.index', ['view' => $key] + collect($filters)->except('status')->all()) }}" @if($key === $view) aria-current="true" @endif>{{ $name }}</a>@endforeach
        @foreach($saved as $f)<a href="{{ route('tickets.index', $f->filters) }}">★ {{ $f->name }}</a>@endforeach
    </nav>
    <section class="sheet">
        @if($tickets->isEmpty())<p class="p-4 mb-0">Không có ticket nào khớp. Thử bỏ bớt bộ lọc hoặc chọn “Tất cả”.</p>@else<x-ticket-table :tickets="$tickets" />@endif
    </section>
    <div class="mt-3">{{ $tickets->links() }}</div>

    <div class="offcanvas offcanvas-end" tabindex="-1" id="filters" aria-labelledby="filters-title">
        <div class="offcanvas-header"><h2 class="offcanvas-title" id="filters-title">Bộ lọc</h2><button class="btn-close" data-bs-dismiss="offcanvas" aria-label="Đóng"></button></div>
        <div class="offcanvas-body">
            <form action="{{ route('tickets.index') }}" class="d-grid gap-3">
                <input type="hidden" name="view" value="{{ $view }}">
                <x-f name="q" label="Từ khóa" :value="$filters['q'] ?? ''" />
                <x-f name="status" label="Trạng thái" type="select" empty="Theo nhóm đang chọn" :value="$filters['status'] ?? ''" :options="collect(\App\Enums\TicketStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])" />
                <x-f name="priority" label="Ưu tiên" type="select" empty="Tất cả" :value="$filters['priority'] ?? ''" :options="config('ticketing.priorities')" />
                <x-f name="customer" label="Khách hàng" type="select" empty="Tất cả" :value="$filters['customer'] ?? ''" :options="$customers->pluck('name', 'id')" />
                <x-f name="category" label="Loại yêu cầu" type="select" empty="Tất cả" :value="$filters['category'] ?? ''" :options="$categories->mapWithKeys(fn ($c) => [$c->id => $c->code.' · '.$c->name])" />
                <x-f name="team" label="Nhóm" type="select" empty="Tất cả" :value="$filters['team'] ?? ''" :options="$teams->pluck('name', 'id')" />
                <x-f name="assignee" label="Người xử lý" type="select" empty="Tất cả" :value="$filters['assignee'] ?? ''" :options="$people->pluck('name', 'id')" />
                <x-f name="support" label="Đầu mối Support" type="select" empty="Tất cả" :value="$filters['support'] ?? ''" :options="$people->pluck('name', 'id')" />
                <x-f name="tag" label="Nhãn" :value="$filters['tag'] ?? ''" />
                <x-f name="sort" label="Sắp xếp" type="select" :value="$filters['sort'] ?? 'due'" :options="\App\Services\TicketFinder::SORTS" />
                <div class="d-flex gap-2"><button class="btn btn-primary">Áp dụng</button><a class="btn btn-outline-secondary" href="{{ route('tickets.index') }}">Xóa bộ lọc</a></div>
            </form>
            @if($filters)
            <form method="post" action="{{ route('tickets.filters.store') }}" class="d-grid gap-2 border-top mt-4 pt-3">@csrf
                <input type="hidden" name="filters" value="{{ json_encode($filters) }}"><x-f name="name" label="Lưu bộ lọc đang dùng với tên" required maxlength="80" /><div><button class="btn btn-outline-secondary">Lưu bộ lọc</button></div></form>
            @endif
            @foreach($saved as $f)<form method="post" action="{{ route('tickets.filters.destroy', $f) }}" class="d-flex justify-content-between align-items-center mt-2">@csrf @method('DELETE')<span>{{ $f->name }}</span><button class="btn btn-sm btn-outline-secondary">Xóa</button></form>@endforeach
        </div>
    </div>
</x-layout>
