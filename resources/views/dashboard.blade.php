<x-layout title="Tổng quan">
    @php($names = \App\Services\TicketFinder::QUICK)
    <div class="page-head"><h1>Tổng quan</h1><span class="text-secondary num">{{ vn(now(), 'H:i · d/m/Y') }}</span></div>
    <div class="tally mb-3">
        @if($inboxNew !== null)<a href="{{ route('inbox.index') }}" @class(['zero' => ! $inboxNew])><b>{{ $inboxNew }}</b>Thư mới</a>@endif
        @foreach($counts as $view => $n)
            <a href="{{ route('tickets.index', ['view' => $view]) }}" @class(['zero' => ! $n, 'hot' => $n && in_array($view, ['urgent', 'overdue', 'mail_problem'])])><b>{{ $n }}</b>{{ $names[$view] }}</a>
        @endforeach
    </div>
    <div class="row g-3">
        <div class="{{ $load->isNotEmpty() ? 'col-xl-8' : 'col-12' }}">
            <section class="sheet"><header><h2>Cần xử lý trước</h2><a href="{{ route('tickets.index') }}">Mở danh sách đầy đủ</a></header>
                @if($attention->isEmpty())<p class="in mb-0">Không có ticket đang mở trong phạm vi của bạn.</p>@else<x-ticket-table :tickets="$attention" />@endif
            </section>
        </div>
        @if($load->isNotEmpty())
        <div class="col-xl-4"><section class="sheet"><header><h2>Tải theo người</h2></header>
            <table class="table"><thead><tr><th>Người xử lý</th><th class="text-end">Đang giữ</th><th class="text-end">Chờ</th><th class="text-end">Quá hạn</th></tr></thead><tbody>
            @foreach($load as $row)<tr><td><a href="{{ route('tickets.index', ['assignee' => $row->id]) }}">{{ $row->name }}</a></td><td class="text-end num">{{ $row->total }}</td><td class="text-end num">{{ $row->waiting }}</td><td @class(['text-end num', 'late' => $row->overdue > 0])>{{ $row->overdue }}</td></tr>@endforeach
            </tbody></table></section></div>
        @endif
    </div>
</x-layout>
