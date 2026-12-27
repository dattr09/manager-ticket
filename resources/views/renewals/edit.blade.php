<x-layout :title="$renewal->exists ? 'Sửa hạn' : 'Thêm hạn'">
    <div class="page-head"><h1>{{ $renewal->exists ? 'Sửa hạn' : 'Thêm hạn' }}</h1></div>
    <form method="post" action="{{ route('renewals.save', $renewal->exists ? $renewal : null) }}" data-ajax class="sheet form-page">@csrf
        <div class="in row gy-3">
            <x-f col="col-md-6" name="customer_id" label="Khách hàng" type="select" :options="$customers" empty="Chọn khách" required :value="$renewal->customer_id" />
            <x-f col="col-md-6" name="kind" label="Loại" type="select" :options="config('ticketing.renewal_kinds')" required :value="$renewal->kind" />
            <x-f col="col-12" name="label" label="Tên miền, gói hoặc nhà cung cấp" :value="$renewal->label" />
            <x-f col="col-md-4" name="expires_on" label="Ngày hết hạn hoặc ngày bảo trì tới" type="date" required :value="$renewal->expires_on?->format('Y-m-d')" />
            <x-f col="col-md-4" name="cycle_months" label="Chu kỳ" type="select" :options="config('ticketing.renewal_cycles')" empty="Không lặp" :value="$renewal->cycle_months" hint="Dùng để gợi ý ngày hết hạn tiếp theo." />
            <x-f col="col-md-4" name="remind_days" label="Nhắc trước (ngày)" type="number" min="1" max="180" required :value="$renewal->remind_days" />
            <x-f col="col-12" name="note" label="Ghi chú" :value="$renewal->note" maxlength="500" />
            <x-f col="col-12" name="is_active" label="Theo dõi và nhắc hạn này" type="checkbox" :value="$renewal->is_active" />
        </div>
        <footer class="in border-top"><button class="btn btn-primary">Lưu hạn</button></footer>
    </form>
</x-layout>
