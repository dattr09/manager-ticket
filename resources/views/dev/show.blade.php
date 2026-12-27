<x-layout :title="$customer->name" dev>
    <div class="page-head"><div><h1>{{ $customer->name }}</h1>@if($customer->website_url)<x-link :url="$customer->website_url" />@endif
        <div class="small text-secondary">{{ collect(['PM' => $customer->pm, 'Account' => $customer->account_manager, 'Dev' => $customer->devs])->filter()->map(fn ($name, $role) => "$role: $name")->join(' · ') }}</div></div></div>
    <x-flash />
    <div class="stack">
        @if(filled($customer->accounts))
        <section class="sheet"><header><h2>Tài khoản truy cập</h2><form method="post" action="{{ route('dev.accounts', $customer->share_token) }}" data-reveal="#accounts">@csrf<button class="btn btn-sm btn-outline-secondary">Hiện tài khoản</button></form></header>
            <div class="in" id="accounts" hidden><pre class="mono wrap mb-2"></pre><button class="btn btn-sm btn-outline-secondary" type="button" data-copy="#accounts pre">Sao chép</button></div></section>
        @endif
        @forelse($tickets as $t)@include('dev._ticket')@empty<section class="sheet"><p class="in mb-0">{{ $reported->isEmpty() ? 'Không có yêu cầu nào đang mở.' : 'Đã xong hết các yêu cầu.' }}</p></section>@endforelse
        @if($reported->isNotEmpty())<h2 class="mt-2 mb-0">Đã báo xong ({{ $reported->count() }})</h2>@foreach($reported as $t)@include('dev._ticket')@endforeach @endif
        @if($finished->isNotEmpty())<details><summary>{{ $finished->count() }} yêu cầu hoàn tất gần đây</summary><div class="stack pt-3">@foreach($finished as $t)@include('dev._ticket')@endforeach</div></details>@endif
    </div>
</x-layout>
