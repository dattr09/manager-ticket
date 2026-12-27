@props(['title', 'dev' => false])
{{-- dev: trang mở bằng link, không có menu của Support --}}
@php($me = $dev ? null : auth()->user())
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if($dev)<meta name="robots" content="noindex, nofollow">@endif
    <title>{{ $title }} · Cánh Cam Ticket</title>
    <link rel="icon" href="{{ asset_url('/favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset_url('/assets/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset_url('/assets/app.css') }}">
    <script src="{{ asset_url('/assets/bootstrap.bundle.min.js') }}" defer></script>
    <script src="{{ asset_url('/assets/app.js') }}" defer></script>
</head>
<body>
@if($me)
@php($badges = ['renewals.index' => \App\Models\Renewal::due()->count(), 'replies' => \App\Models\Ticket::where('status', 'dev_done')->count()])
{{-- Cookie do app.js ghi, đọc ở máy chủ để trang không bị giật khi mở. --}}
@php($mini = request()->cookie('menu') === 'mini')
<div @class(['shell', 'mini' => $mini])>
    <aside class="side offcanvas-lg offcanvas-start" tabindex="-1" id="menu" aria-label="Menu chính">
        <div class="d-flex justify-content-between align-items-start">
            <a class="brand" href="{{ route('tickets.index') }}"><img class="brand-mark" src="{{ asset_url('/favicon.svg') }}" alt=""><span class="text">Cánh Cam Ticket</span></a>
            <button type="button" class="btn-close d-lg-none mt-2" data-bs-dismiss="offcanvas" data-bs-target="#menu" aria-label="Đóng menu"></button>
        </div>
        <nav>
            @foreach(array_filter([['tickets.index', 'Yêu cầu', 'list', ['tickets.*']], ['report', 'Gửi dev', 'send', ['report']], ['replies', 'Phản hồi khách', 'reply', ['replies']], ['customers.index', 'Khách hàng', 'users', ['customers.*']], ['renewals.index', 'Nhắc hạn', 'bell', ['renewals.*']], $me->is_admin ? ['settings', 'Cài đặt', 'settings', ['settings', 'users.*']] : null]) as [$route, $text, $icon, $match])
                <a href="{{ route($route) }}" title="{{ $text }}" @if(request()->routeIs(...$match)) aria-current="page" @endif><x-icon :name="$icon" /><span class="text">{{ $text }}</span>@if($badges[$route] ?? 0) <span class="count">{{ $badges[$route] }}</span>@endif</a>
            @endforeach
        </nav>
        <button class="fold d-none d-lg-flex" type="button" id="fold" title="Thu gọn hoặc mở rộng menu" aria-controls="menu" aria-expanded="{{ $mini ? 'false' : 'true' }}"><x-icon name="collapse" /><span class="text">Thu gọn menu</span></button>
    </aside>
    <div class="wrap">
        <div class="top">
            <button class="btn btn-outline-secondary text-nowrap flex-shrink-0 d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#menu" aria-controls="menu">Menu</button>
            <form class="find" action="{{ route('tickets.index') }}" role="search">
                <input class="form-control" type="search" name="q" value="{{ request()->routeIs('tickets.index') ? request('q') : '' }}" placeholder="Tìm khách, nội dung, người làm" aria-label="Tìm yêu cầu">
            </form>
            <div class="ms-auto d-flex gap-2 align-items-center">
                <a class="btn btn-primary text-nowrap" href="{{ route('tickets.create') }}"><span class="d-none d-sm-inline">Thêm yêu cầu</span><span class="d-sm-none">Thêm</span></a>
                <div class="dropdown">
                    <button class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><span class="d-none d-xl-inline">{{ $me->name }}</span><span class="d-xl-none">{{ \Illuminate\Support\Str::of($me->name)->explode(' ')->last() }}</span></button>
                    <div class="dropdown-menu dropdown-menu-end">
                        <a class="dropdown-item" href="{{ route('account.show') }}">Tài khoản và bảo mật</a>
                        <form method="post" action="{{ route('logout') }}" data-logout>@csrf<button class="dropdown-item">Đăng xuất</button></form>
                    </div>
                </div>
            </div>
        </div>
        <main class="page">
            <x-flash />
            {{ $slot }}
        </main>
    </div>
</div>
@elseif($dev)
<main class="page dev">
    {{ $slot }}
</main>
@else
<main class="login">
    <a class="d-flex align-items-center gap-2 mb-4 text-decoration-none text-reset fw-bold fs-5" href="{{ route('login') }}"><img class="brand-mark" src="{{ asset_url('/favicon.svg') }}" alt="">Cánh Cam Ticket</a>
    <x-flash />
    {{ $slot }}
</main>
@endif
</body>
</html>
