<x-mail::message>
@if($renewals->isEmpty())
Đây là thư thử. Hệ thống gửi được thư nhắc hạn.
@else
# Các hạn cần xử lý

<x-mail::table>
| Khách | Loại | Hết hạn | Còn lại |
|:--|:--|:--|:--|
@foreach($renewals as $r)
| {{ str_replace('|', '/', $r->customer->name) }} | {{ label('renewal_kinds', $r->kind) }} {{ str_replace('|', '/', (string) $r->label) }} | {{ $r->expires_on->format('d/m/Y') }} | {{ $r->dueText() }} |
@endforeach
</x-mail::table>

Đã gia hạn xong thì bấm “Đã gia hạn” trên trang Nhắc hạn để không bị nhắc nữa.
@endif

<x-mail::button :url="route('renewals.index')">
Mở trang Nhắc hạn
</x-mail::button>
</x-mail::message>
