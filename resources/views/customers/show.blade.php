<x-layout :title="$customer->name">
    <div class="page-head">
        <div><h1>{{ $customer->name }} @unless($customer->is_active)<span class="st st-off">Ngừng chăm sóc</span>@endunless</h1>@if($customer->website_url)<x-link :url="$customer->website_url" />@endif</div>
        <div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-secondary" href="{{ route('customers.edit', $customer) }}">Sửa khách</a><a class="btn btn-primary" href="{{ route('tickets.create', ['customer' => $customer->id]) }}">Thêm ý</a></div>
    </div>
    <div class="stack">
        <section class="sheet"><header><h2>Yêu cầu</h2>
            @if($all)<a href="{{ route('customers.show', $customer) }}">Chỉ xem đang mở</a>@elseif($hidden)<a href="{{ route('customers.show', [$customer, 'all' => 1]) }}">Xem cả {{ $hidden }} yêu cầu đã xong hoặc hủy</a>@endif</header>
            @if($tickets->isEmpty())<p class="in mb-0">Không có yêu cầu nào đang mở.</p>
            @else
            <div class="rows">
            @foreach($tickets as $t)@php($t->setRelation('customer', $customer))
                <div class="item" id="y{{ $t->number }}">
                    <details @if($tickets->count() === 1) open @endif><summary><span class="n num">Ý {{ $t->number }}</span><span class="wrap"><strong>{{ $t->title(160) }}</strong>
                        <span class="d-block small text-secondary">{{ collect([$t->assignee ?: 'Chưa có người làm', $t->group?->name ?? 'Chưa chọn mảng', 'gửi '.$t->received_on->format('d/m/Y'), label('sources', $t->source), $t->files->isNotEmpty() ? $t->files->count().' tệp' : null, $t->effort, $t->report_note])->filter()->join(' · ') }}@if($t->deadline) · deadline <x-deadline :ticket="$t" />@endif</span></span></summary>
                        <div class="body">
                            <x-rich :text="$t->content" />
                            @if($t->error_url)<p class="mb-0 mt-2">Link lỗi: <x-link :url="$t->error_url" /></p>@endif
                            @if($t->files->isNotEmpty())<div class="shots" data-gallery>@foreach($t->files as $file)<a href="{{ route('files.show', $file) }}" target="_blank" @if($file->isImage()) data-zoom="{{ $file->original_name }}" @endif>@if($file->isImage())<img src="{{ route('files.show', $file) }}" alt="{{ $file->original_name }}" loading="lazy">@else{{ $file->original_name }}@endif</a>@endforeach</div>@endif
                            @if($t->support_note)<h3 class="mt-3">Support note</h3><x-rich :text="$t->support_note" />@endif
                            @if($t->dev_note)<h3 class="mt-3">Kỹ thuật note</h3><x-rich :text="$t->dev_note" />@endif
                            <a class="btn btn-sm btn-outline-secondary mt-3" href="{{ route('tickets.show', $t) }}">Sửa, xem lịch sử</a>
                        </div></details>
                    <x-status-form :ticket="$t" />
                </div>
            @endforeach
            </div>
            @endif
        </section>
        <div class="row g-3">
            <div class="col-lg-6"><section class="sheet h-100"><header><h2>Link cho dev</h2></header><div class="in d-grid gap-3">
                @if($customer->is_active)
                <div class="input-group"><input class="form-control" id="share" readonly value="{{ $customer->shareUrl() }}" aria-label="Link cho dev"><button class="btn btn-outline-secondary" type="button" data-copy="#share">Sao chép</button></div>
                <div class="small text-secondary">Dev phải đăng nhập, và chỉ mở được khi có tên trong mục Dev của khách hoặc đang được giao một ý.</div>
                @if($withoutAccount)<div class="notice small">Chưa có tài khoản đăng nhập: {{ implode(', ', $withoutAccount) }}.@if(auth()->user()->is_admin) <a href="{{ route('users.create', ['role' => 'dev', 'name' => $withoutAccount[0]]) }}">Tạo tài khoản dev</a>@else Nhờ quản trị viên tạo.@endif</div>@endif
                <div class="d-flex flex-wrap gap-2"><a class="btn btn-sm btn-outline-secondary" href="{{ $customer->shareUrl() }}" target="_blank">Xem trang dev thấy</a>
                <form method="post" action="{{ route('customers.share', $customer) }}" data-ajax data-confirm="Đổi link? Link đã gửi trước đây sẽ không mở được nữa.">@csrf<button class="btn btn-sm btn-outline-secondary">Đổi link</button></form></div>
                @else<p class="mb-0">Khách đã ngừng chăm sóc nên link không mở được.</p>@endif
            </div></section></div>
            <div class="col-lg-6"><section class="sheet h-100"><header><h2>Thông tin khách</h2></header><div class="in">
                <dl class="facts"><dt>PM</dt><dd>{{ $customer->pm ?: '—' }}</dd><dt>Account</dt><dd>{{ $customer->account_manager ?: '—' }}</dd><dt>Dev</dt><dd>{{ $customer->devs ?: '—' }}</dd><dt>Liên hệ</dt><dd>{{ $customer->contact_name ?: '—' }}</dd><dt>Điện thoại</dt><dd>{{ $customer->phone ?: '—' }}</dd><dt>Email</dt><dd>{{ $customer->email ?: '—' }}</dd><dt>Ghi chú</dt><dd class="prose">{{ $customer->notes ?: '—' }}</dd>
                <dt>Tài khoản</dt><dd><a href="{{ route('customers.accounts', $customer) }}">{{ filled($customer->accounts) ? 'Xem tài khoản truy cập' : 'Thêm tài khoản truy cập' }}</a></dd></dl>
            </div></section></div>
        </div>
        <section class="sheet"><header><h2>Bảo trì, hosting, domain, SSL</h2><a href="{{ route('renewals.create', ['customer' => $customer->id]) }}">Thêm hạn</a></header>
            @if($customer->renewals->isEmpty())<p class="in mb-0">Chưa có hạn nào. Thêm hạn để được nhắc trước khi hết.</p>
            @else<table class="table tickets"><tbody>@foreach($customer->renewals as $r)@php($r->setRelation('customer', $customer))@include('renewals._row', ['withCustomer' => false])@endforeach</tbody></table>@endif
        </section>
    </div>
</x-layout>
