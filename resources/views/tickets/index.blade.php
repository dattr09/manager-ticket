<x-layout title="Yêu cầu">
    <div class="page-head"><h1>Yêu cầu</h1><a class="btn btn-outline-secondary" href="{{ route('report') }}">Tổng hợp gửi dev</a></div>
    @php($keep = array_intersect_key($filter, ['group' => 1, 'assignee' => 1, 'q' => 1]))
    @php($openTotal = $counts->only(config('ticketing.open_statuses'))->sum())
    <nav class="views" aria-label="Lọc theo trạng thái">
        @foreach(['open' => ['Đang mở', $openTotal], 'late' => ['Quá deadline', $late]] + collect(config('ticketing.statuses'))->map(fn ($n, $k) => [$n, $counts[$k] ?? 0])->all() + ['all' => ['Tất cả', $counts->sum()]] as $key => [$name, $total])
            <a href="{{ route('tickets.index', ['status' => $key] + $keep) }}" @if($key === $status) aria-current="page" @endif>{{ $name }} <span class="num">{{ $total }}</span></a>
        @endforeach
    </nav>
    <section class="sheet">
        <form class="in d-flex flex-wrap gap-2 border-bottom" action="{{ route('tickets.index') }}">
            <input type="hidden" name="status" value="{{ $status }}">
            @if(! empty($filter['q']))<input type="hidden" name="q" value="{{ $filter['q'] }}">@endif
            <select class="form-select w-auto" name="group" aria-label="Mảng" data-autosubmit><option value="">Mọi mảng</option>@foreach($groups as $id => $name)<option value="{{ $id }}" @selected($id == ($filter['group'] ?? null))>{{ $name }}</option>@endforeach</select>
            <select class="form-select w-auto" name="assignee" aria-label="Người làm" data-autosubmit><option value="">Mọi người làm</option>@foreach($assignees as $name)<option @selected($name === ($filter['assignee'] ?? null))>{{ $name }}</option>@endforeach</select>
            <noscript><button class="btn btn-outline-secondary">Lọc</button></noscript>
            @if($keep)<a class="btn btn-link" href="{{ route('tickets.index') }}">Bỏ lọc</a>@endif
        </form>
        @if($rows->isEmpty())
            <p class="in mb-0">{{ $counts->isEmpty() && ! $keep ? 'Chưa có yêu cầu nào. Bấm Thêm yêu cầu để ghi yêu cầu đầu tiên của khách.' : 'Không có yêu cầu nào khớp.' }}</p>
        @else
        <table class="table tickets"><thead><tr><th>Khách</th><th>Yêu cầu</th><th>Mảng, người làm</th><th>Deadline</th><th>Trạng thái</th></tr></thead><tbody>
            @foreach($rows as $row)
            @php($items = $tickets[$row->customer_id])
            @php($customer = $items->first()->customer)
            @php($open = route('customers.show', $items->every->isOpen() ? $customer : [$customer, 'all' => 1]))
            <tr>
                <td class="col-who"><a class="fw-semibold" href="{{ $open }}">{{ $customer->name }}</a><div class="small text-secondary">{{ $row->total }} ý · mới nhất {{ $items->max('received_on')->format('d/m') }}</div></td>
                <td><x-items :tickets="$items" :url="$open" :max="3" /></td>
                <td>{{ $items->map(fn ($t) => $t->assignee ?: 'Chưa có người làm')->unique()->join(', ') }}<div class="small text-secondary">{{ $items->map(fn ($t) => $t->group?->name ?? 'Chưa chọn mảng')->unique()->join(', ') }}</div></td>
                <td><x-deadline :ticket="$items->whereNotNull('deadline')->sortBy(fn ($t) => [! $t->isOpen(), $t->deadline])->first() ?? $items->first()" /></td>
                <td class="col-status"><div class="d-flex flex-wrap gap-1"><x-st-count :tickets="$items" /></div></td>
            </tr>
            @endforeach
        </tbody></table>
        @endif
    </section>
    <div class="mt-3">{{ $rows->links() }}</div>
</x-layout>
