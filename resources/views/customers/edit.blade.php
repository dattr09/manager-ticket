<x-layout :title="$customer->exists ? 'Sửa '.$customer->name : 'Thêm khách'">
    <div class="page-head"><h1>{{ $customer->exists ? 'Sửa '.$customer->name : 'Thêm khách' }}</h1></div>
    <form method="post" action="{{ route('customers.save', $customer->exists ? $customer : null) }}" data-ajax class="sheet form-page">@csrf
        <div class="in row gy-3">
            <x-f col="col-md-6" name="name" label="Tên khách" required :value="$customer->name" maxlength="191" />
            <x-f col="col-md-6" name="website_url" label="Website" type="url" :value="$customer->website_url" placeholder="https://" />
            <x-f col="col-md-4" name="contact_name" label="Người liên hệ" :value="$customer->contact_name" />
            <x-f col="col-md-4" name="phone" label="Điện thoại / Zalo" :value="$customer->phone" />
            <x-f col="col-md-4" name="email" label="Email" type="email" :value="$customer->email" />
            <x-f col="col-12" name="notes" label="Ghi chú nội bộ" type="textarea" :value="$customer->notes" hint="Chỉ team Support thấy." />
            <x-f col="col-12" name="is_active" label="Đang chăm sóc" type="checkbox" :value="$customer->is_active" hint="Bỏ chọn thì link của khách không mở được và các hạn của khách không được nhắc nữa." />
        </div>
        <footer class="in border-top"><button class="btn btn-primary">Lưu khách hàng</button></footer>
    </form>
</x-layout>
