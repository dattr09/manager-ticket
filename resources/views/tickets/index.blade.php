<x-layout title="Yêu cầu">
    <div class="page-head"><h1>Yêu cầu</h1><a class="btn btn-outline-secondary" href="{{ route('report') }}">Tổng hợp gửi dev</a></div>
    @if($due->isNotEmpty())
        <section class="notice mb-3" aria-label="Hạn cần xử lý">
            <strong>{{ $due->count() }} hạn cần xử lý:</strong>
            @foreach($due->take(4) as $r)<span>{{ label('renewal_kinds', $r->kind) }} {{ $r->customer->name }} ({{ mb_strtolower($r->dueText()) }}){{ $loop->last ? '' : ',' }}</span> @endforeach
            <a href="{{ route('renewals.index') }}">Xem tất cả</a>
        </section>
    @endif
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
        @if($tickets->isEmpty())
            <p class="in mb-0">{{ $counts->isEmpty() && ! $keep ? 'Chưa có yêu cầu nào. Bấm Thêm yêu cầu để ghi yêu cầu đầu tiên của khách.' : 'Không có yêu cầu nào khớp.' }}</p>
        @else
        <table class="table tickets"><thead><tr><th>Khách</th><th>Yêu cầu</th><th>Mảng, người làm</th><th>Deadline</th><th>Trạng thái</th></tr></thead><tbody>
            @foreach($tickets as $t)
            <tr>
                <td class="col-who"><a class="fw-semibold" href="{{ route('customers.show', $t->customer) }}">{{ $t->customer->name }}</a><div class="small text-secondary">Ý {{ $t->number }} · {{ $t->received_on->format('d/m') }}</div></td>
                <td class="wrap"><a class="subject" href="{{ route('tickets.show', $t) }}">{{ $t->title() }}</a><div class="small text-secondary">{{ collect([label('sources', $t->source), $t->files_count ? $t->files_count.' tệp' : null, $t->report_note])->filter()->join(' · ') }}</div></td>
                <td>{{ $t->assignee ?: 'Chưa có người làm' }}<div class="small text-secondary">{{ $t->group?->name ?? 'Chưa chọn mảng' }}</div></td>
                <td><x-deadline :ticket="$t" /></td>
                <td class="col-status"><x-status-form :ticket="$t" /></td>
            </tr>
            @endforeach
        </tbody></table>
        @endif
    </section>
    <div class="mt-3">{{ $tickets->links() }}</div>
</x-layout>
