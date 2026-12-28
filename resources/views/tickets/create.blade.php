<x-layout title="Thêm yêu cầu">
    <div class="page-head"><h1>Thêm yêu cầu</h1></div>
    <form method="post" action="{{ route('tickets.store') }}" enctype="multipart/form-data" data-ajax data-draft="ticket-new" autocomplete="off" class="sheet">
        @csrf
        <div class="in row gy-3">
            <div class="col-lg-6" id="customer-pick" data-lookup="{{ route('customers.lookup') }}" data-create="{{ route('customers.create') }}" data-devs="{{ json_encode($devs) }}">
                <x-f name="customer" label="Link website của khách" required :value="$customer?->website_url ?? $customer?->name" list="customers" maxlength="1000" data-no-draft="1" :autofocus="! $customer" placeholder="Dán link bất kỳ trên website, hoặc gõ tên khách" />
                <datalist id="customers">@foreach($customers as $name)<option value="{{ $name }}">@endforeach</datalist>
                <div class="found" id="customer-found" role="status" hidden></div>
                <div class="notice mt-2" id="customer-new" hidden>
                    <x-f name="customer_name" label="Khách mới, nhập tên khách" maxlength="191" data-no-draft="1" />
                    <a class="d-inline-block mt-2" id="customer-full" href="{{ route('customers.create', ['ticket' => 1]) }}">Nhập luôn PM, Account, Dev, tài khoản truy cập</a>
                </div>
            </div>
            <x-f col="col-lg-2" name="source" label="Nhận qua" type="select" :options="config('ticketing.sources')" required value="zalo" />
            <div class="col-lg-auto ms-lg-auto save-top"><button class="btn btn-primary">Lưu yêu cầu</button></div>
        </div>
        <div class="lines border-top" id="lines" data-max="{{ config('ticketing.max_items') }}">
            <div class="line line-head" aria-hidden="true"><span>Yêu cầu của khách</span><span>Deadline</span><span>Link xem lỗi</span><span>Support note</span><span>Số giờ</span><span>Mảng</span><span>Người thực hiện</span><span>Ảnh, tệp</span><span></span></div>
            @include('tickets._row')
        </div>
        <div class="in"><button class="btn btn-outline-secondary" type="button" id="add-line">+ Thêm ý</button>
            <span class="small text-secondary ms-2">Dán ảnh chụp Zalo (Ctrl+V hoặc ⌘V) vào ô của ý nào thì ảnh vào ý đó.</span></div>
    </form>
</x-layout>
