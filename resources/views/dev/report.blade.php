<x-layout title="Gửi dev">
    <div class="page-head"><h1>Tổng hợp gửi dev</h1></div>
    @if($groups->isEmpty())<section class="sheet"><p class="in mb-0">Không có yêu cầu nào đang chờ dev.</p></section>
    @else
    <form id="report-form" method="post" action="{{ route('report.sent') }}" data-text-url="{{ route('report.text') }}" data-ajax autocomplete="off" class="split">@csrf
        <div class="stack">
            @foreach($groups as $heading => $tickets)
            <section class="sheet"><header><h2>{{ $heading }}</h2></header><div class="rows">
                @foreach($tickets->groupBy('customer_id') as $items)
                <div><a class="fw-semibold" href="{{ route('customers.show', $items->first()->customer) }}">{{ $items->first()->customer->name }}</a>
                @foreach($items as $t)
                <div class="pick mt-2"><input class="form-check-input" type="checkbox" name="ids[]" value="{{ $t->id }}" id="t{{ $t->id }}" checked>
                    <label class="wrap" for="t{{ $t->id }}"><strong>Ý {{ $t->number }}</strong> {{ $t->title(110) }}<span class="d-block small text-secondary">{{ collect([$t->assignee ?: 'Chưa có người làm', $t->deadline ? 'deadline '.$t->deadline->format('d/m') : null, $t->report_note])->filter()->join(' · ') }}</span></label>
                    <div class="text-end"><x-st :status="$t->status" /><a class="d-block small" href="{{ route('tickets.show', $t) }}">Sửa</a></div></div>
                @endforeach</div>
                @endforeach</div></section>
            @endforeach
        </div>
        <section class="sheet sticky"><header><h2>Tin gửi vào nhóm chat</h2></header><div class="in d-grid gap-3">
            <textarea class="form-control" id="report-text" rows="18" aria-label="Tin gửi dev" data-no-draft="1">{{ $text }}</textarea>
            <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" type="button" data-copy="#report-text">Sao chép tin</button><button class="btn btn-outline-secondary">Đánh dấu đã gửi dev</button></div>
            <p class="small text-secondary mb-0">Đánh dấu đã gửi sẽ chuyển các yêu cầu Mới đang chọn sang Đã gửi dev.</p>
        </div></section>
    </form>
    @endif
</x-layout>
