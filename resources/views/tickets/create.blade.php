<x-layout title="Thêm yêu cầu">
    <div class="page-head"><h1>Thêm yêu cầu</h1></div>
    <form method="post" action="{{ route('tickets.store') }}" enctype="multipart/form-data" data-ajax data-draft="ticket-new" autocomplete="off" class="sheet form-page">
        @csrf
        <div class="in row gy-3">
            <x-f col="col-12" name="customer_name" label="Khách hàng" required :value="$customer?->name" list="customers" maxlength="191" data-no-draft="1" :autofocus="! $customer" hint="Gõ để chọn khách đã có. Tên chưa có sẽ được tạo khách mới." />
            <datalist id="customers">@foreach($customers as $name)<option value="{{ $name }}">@endforeach</datalist>
            @include('tickets._fields')
            <details class="col-12"><summary>Thêm link lỗi, số giờ, ghi chú</summary><div class="row gy-3 pt-3">@include('tickets._more')</div></details>
        </div>
        <footer class="in border-top d-flex flex-wrap gap-2">
            <button class="btn btn-primary">Lưu yêu cầu</button>
            <button class="btn btn-outline-secondary" name="next" value="1">Lưu và thêm ý tiếp</button>
        </footer>
    </form>
</x-layout>
