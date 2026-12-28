@props(['tickets', 'url', 'max' => null, 'status' => false])
{{-- Các ý của một khách, mỗi ý một dòng. Bấm vào thì mở đúng ý đó ở trang của khách. --}}
<ul class="items">
    @foreach($max ? $tickets->take($max) : $tickets as $t)<li><a class="subject" href="{{ $url }}#y{{ $t->number }}"><span class="n num">Ý {{ $t->number }}</span>{{ $t->title() }}</a>@if($status)<x-deadline :ticket="$t" /><x-st :status="$t->status" />@endif</li>@endforeach
    @if($max && $tickets->count() > $max)<li><a class="small" href="{{ $url }}">Xem thêm {{ $tickets->count() - $max }} ý</a></li>@endif
</ul>
