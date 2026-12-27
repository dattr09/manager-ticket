<x-layout title="Nhắc hạn">
    <div class="page-head"><h1>Nhắc hạn</h1><a class="btn btn-outline-secondary" href="{{ route('renewals.create') }}">Thêm hạn</a></div>
    <nav class="views" aria-label="Lọc theo loại">
        <a href="{{ route('renewals.index') }}" @if(! $kind) aria-current="page" @endif>Tất cả</a>
        @foreach(config('ticketing.renewal_kinds') as $key => $name)<a href="{{ route('renewals.index', ['kind' => $key]) }}" @if($key === $kind) aria-current="page" @endif>{{ $name }}</a>@endforeach
    </nav>
    <section class="sheet">
        @if($renewals->isEmpty())<p class="in mb-0">Chưa có hạn nào. Thêm hạn bảo trì, hosting, domain hoặc SSL để được nhắc trước khi hết.</p>
        @else<table class="table tickets"><thead><tr><th>Loại</th><th>Khách</th><th>Ngày hết hạn</th><th>Còn lại</th><th>Ghi chú</th><th>Chuyển sang hạn mới</th></tr></thead><tbody>
        @foreach($renewals as $r)@include('renewals._row', ['withCustomer' => true])@endforeach</tbody></table>@endif
    </section>
    <p class="text-secondary mt-3">Thư nhắc gửi tới {{ $recipients ? implode(', ', $recipients) : 'chưa có ai' }}, vào ngày bắt đầu nhắc của từng hạn, rồi khi còn 14, 7, 3, 1 ngày, đúng ngày hết hạn và mỗi tuần nếu đã quá hạn.</p>
</x-layout>
