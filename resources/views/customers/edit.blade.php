<x-layout :title="$customer->exists ? 'Sửa '.$customer->name : 'Thêm khách'">
    <div class="page-head"><h1>{{ $customer->exists ? 'Sửa '.$customer->name : 'Thêm khách' }}</h1></div>
    <form method="post" action="{{ route('customers.save', $customer->exists ? $customer : null) }}" data-ajax autocomplete="off" class="sheet form-page">@csrf
        @if($forTicket)<input type="hidden" name="ticket" value="1">@endif
        <div class="in row gy-3">
            <x-f col="col-md-6" name="name" label="Tên khách" required :value="$customer->name" maxlength="191" />
            <x-f col="col-md-6" name="website_url" label="Website" type="url" :value="$customer->website_url" placeholder="https://" />
            <x-f col="col-md-4" name="contact_name" label="Người liên hệ" :value="$customer->contact_name" />
            <x-f col="col-md-4" name="phone" label="Điện thoại / Zalo" :value="$customer->phone" />
            <x-f col="col-md-4" name="email" label="Email" type="email" :value="$customer->email" />
            <x-f col="col-md-4" name="pm" label="PM" :value="$customer->pm" maxlength="100" />
            <x-f col="col-md-4" name="account_manager" label="Account" :value="$customer->account_manager" maxlength="100" />
            <x-f col="col-md-4" name="devs" label="Dev của dự án" :value="$customer->devs" maxlength="500" placeholder="An, Bình" hint="Nhiều người thì cách nhau bằng dấu phẩy. Người đầu tiên được chọn sẵn khi thêm yêu cầu. Ghi đúng tên trên tài khoản dev thì dev mới mở được phiếu." />
            @if($customer->exists)<div class="col-12"><a href="{{ route('customers.accounts', $customer) }}">Xem hoặc sửa tài khoản truy cập</a></div>
            @else<x-f col="col-12" name="accounts" label="Tài khoản truy cập: CMS, hosting, FTP" type="textarea" rows="6" class="mono" spellcheck="false" hint="Được mã hóa khi lưu. Dev được giao khách này thấy khi bấm xem." />@endif
            <x-f col="col-12" name="notes" label="Ghi chú nội bộ" type="textarea" :value="$customer->notes" hint="Chỉ team Support thấy." />
            <x-f col="col-12" name="is_active" label="Đang chăm sóc" type="checkbox" :value="$customer->is_active" hint="Bỏ chọn thì link của khách không mở được và các hạn của khách không được nhắc nữa." />
        </div>
        <footer class="in border-top"><button class="btn btn-primary">{{ $forTicket ? 'Lưu khách và thêm yêu cầu' : 'Lưu khách hàng' }}</button></footer>
    </form>
</x-layout>
