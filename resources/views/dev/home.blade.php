<x-layout title="Việc của tôi" dev>
    <div class="page-head"><h1>Việc của tôi</h1></div>
    <div class="stack">
        @foreach(array_filter(['Được giao cho bạn' => $mine, 'Chưa có người làm' => $free->isNotEmpty() ? $free : null]) as $heading => $tickets)
        <section class="sheet"><header><h2>{{ $heading }}</h2><span class="text-secondary num">{{ $tickets->count() }}</span></header>
            @if($tickets->isEmpty())<p class="in mb-0">Bạn không còn việc nào đang chờ.</p>
            @else<table class="table tickets"><thead><tr><th>Khách</th><th>Yêu cầu</th><th>Deadline</th><th>Trạng thái</th></tr></thead><tbody>
                @foreach($tickets as $t)<tr><td class="col-who wrap">{{ $t->customer->name }}</td>
                    <td class="wrap"><a class="subject" href="{{ $t->customer->shareUrl() }}#y{{ $t->number }}">Ý {{ $t->number }}. {{ $t->title(180) }}</a>@if($t->group || $t->report_note)<div class="small text-secondary">{{ collect([$t->group?->name, $t->report_note])->filter()->join(' · ') }}</div>@endif</td>
                    <td><x-deadline :ticket="$t" /></td><td class="col-status"><x-st :status="$t->status" /></td></tr>@endforeach</tbody></table>@endif
        </section>
        @endforeach
        <section class="sheet"><header><h2>Khách của bạn</h2></header>
            @if($customers->isEmpty())<p class="in mb-0">Chưa có khách nào ghi tên {{ auth()->user()->name }}. Nếu bạn đang có việc, nhờ Support kiểm tra lại tên.</p>
            @else<div class="rows">@foreach($customers as $c)<div class="d-flex justify-content-between gap-3"><a class="wrap" href="{{ $c->shareUrl() }}">{{ $c->name }}</a><span class="small text-secondary text-nowrap">{{ $c->tickets->filter->isWithDev()->count() }} ý đang chờ dev</span></div>@endforeach</div>@endif
        </section>
    </div>
</x-layout>
