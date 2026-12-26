<x-layout title="Lịch">
    <div class="page-head"><h1>Tuần {{ $from->format('d/m') }} đến {{ $from->addDays(6)->format('d/m/Y') }}</h1>
        <div class="btn-group"><a class="btn btn-outline-secondary" href="{{ route('calendar', ['from' => $from->subWeek()->format('Y-m-d')]) }}">Tuần trước</a><a class="btn btn-outline-secondary" href="{{ route('calendar') }}">Tuần này</a><a class="btn btn-outline-secondary" href="{{ route('calendar', ['from' => $from->addWeek()->format('Y-m-d')]) }}">Tuần sau</a></div></div>
    <div class="week mb-3">
        @foreach(range(0, 6) as $i)
            @php($day = $from->addDays($i))
            <div @class(['today' => $day->isToday()])><h3>{{ ['Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy', 'Chủ Nhật'][$i] }} {{ $day->format('d/m') }}</h3>
                @foreach($days[$day->format('Y-m-d')] ?? [] as $e)
                    <a href="{{ $e['url'] }}"><strong @class(['num', 'late' => $e['at']->isPast()])>{{ vn($e['at'], 'H:i') }}</strong> {{ $e['type'] }} · {{ $e['ticket']->website->domain }}<br>{{ \Illuminate\Support\Str::limit($e['title'], 80) }}</a>
                @endforeach
            </div>
        @endforeach
    </div>
    @if($expiring->isNotEmpty())
    <section class="sheet"><header><h2>Dịch vụ hết hạn trong 60 ngày</h2></header><div class="rows">
        @foreach($expiring as $s)<div class="d-flex justify-content-between gap-3"><a href="{{ route('websites.show', $s->website) }}">{{ $s->website->domain }} · {{ label('service_kinds', $s->kind) }}</a><span class="num">{{ $s->ends_on->format('d/m/Y') }}</span></div>@endforeach
    </div></section>
    @endif
</x-layout>
