<x-layout title="Chưa được giao khách này" dev>
    <section class="sheet form-page"><div class="in">
        <h1 class="mb-2">Bạn chưa được giao khách này</h1>
        <p>Nhờ team Support thêm tên <strong>{{ auth()->user()->name }}</strong> vào mục Dev của khách, hoặc chọn bạn làm người thực hiện, rồi mở lại link.</p>
        <a class="btn btn-primary" href="{{ route('dev.home') }}">Xem việc của tôi</a>
    </div></section>
</x-layout>
