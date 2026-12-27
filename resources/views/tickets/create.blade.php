<x-layout title="Thêm yêu cầu">
    <div class="page-head"><h1>Thêm yêu cầu</h1></div>
    <form method="post" action="{{ route('tickets.store') }}" enctype="multipart/form-data" data-ajax data-draft="ticket-new" autocomplete="off" class="sheet form-page">
        @csrf
        <div class="in row gy-3">
            <div class="col-12" id="customer-pick" data-lookup="{{ route('customers.lookup') }}" data-create="{{ route('customers.create') }}">
                <x-f name="customer" label="Link website của khách" required :value="$customer?->website_url ?? $customer?->name" list="customers" maxlength="1000" data-no-draft="1" :autofocus="! $customer" placeholder="Dán link bất kỳ trên website, hoặc gõ tên khách" />
                <datalist id="customers">@foreach($customers as $name)<option value="{{ $name }}">@endforeach</datalist>
                <div class="found" id="customer-found" role="status" hidden></div>
                <div class="notice mt-2" id="customer-new" hidden>
                    <x-f name="customer_name" label="Khách mới, nhập tên khách" maxlength="191" data-no-draft="1" />
                    <a class="d-inline-block mt-2" id="customer-full" href="{{ route('customers.create', ['ticket' => 1]) }}">Nhập luôn PM, Account, Dev, tài khoản truy cập</a>
                </div>
            </div>
            @include('tickets._fields')
            <details class="col-12"><summary>Thêm link lỗi, số giờ, ghi chú</summary><div class="row gy-3 pt-3">@include('tickets._more')</div></details>
        </div>
        <footer class="in border-top d-flex flex-wrap gap-2">
            <button class="btn btn-primary">Lưu yêu cầu</button>
            <button class="btn btn-outline-secondary" name="next" value="1">Lưu và thêm ý tiếp</button>
        </footer>
    </form>
</x-layout>
