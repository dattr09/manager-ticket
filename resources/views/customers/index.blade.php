<x-layout title="Khách hàng">
    <div class="page-head"><h1>Khách hàng</h1><a class="btn btn-outline-secondary" href="{{ route('customers.create') }}">Thêm khách</a></div>
    <section class="sheet">
        <form class="in border-bottom d-flex gap-2" action="{{ route('customers.index') }}"><input class="form-control find-box" type="search" name="q" value="{{ $q }}" placeholder="Tên, website, điện thoại" aria-label="Tìm khách"><button class="btn btn-outline-secondary">Tìm</button></form>
        @if($customers->isEmpty())<p class="in mb-0">{{ $q === '' ? 'Chưa có khách nào. Khách cũng được tạo tự động khi bạn thêm yêu cầu.' : 'Không tìm thấy khách nào.' }}</p>
        @else
        <table class="table tickets"><thead><tr><th>Khách</th><th>Liên hệ</th><th>Yêu cầu đang mở</th><th>Hạn gần nhất</th></tr></thead><tbody>
        @foreach($customers as $c)
            @php($next = $c->renewals->first())
            <tr><td><a class="fw-semibold" href="{{ route('customers.show', $c) }}">{{ $c->name }}</a>@unless($c->is_active) <span class="st st-off">Ngừng</span>@endunless @if($c->website_url)<div class="small wrap"><x-link :url="$c->website_url" /></div>@endif</td>
            <td>{{ $c->contact_name }}<div class="small text-secondary">{{ $c->phone }}</div></td>
            <td class="num">{{ $c->open_count }}<span class="d-md-none"> yêu cầu đang mở</span></td>
            <td>@if($next)<span class="st st-{{ $next->tone() }}">{{ label('renewal_kinds', $next->kind) }}: {{ mb_strtolower($next->dueText()) }}</span>@else<span class="text-secondary">—</span>@endif</td></tr>
        @endforeach</tbody></table>
        @endif
    </section>
    <div class="mt-3">{{ $customers->links() }}</div>
</x-layout>
