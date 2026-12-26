@props(['title', 'wide' => false])
@php($me = auth()->user())
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · Cánh Cam Ticket</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/assets/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/app.css?v={{ filemtime(public_path('assets/app.css')) }}">
</head>
<body>
@if($me)
@php($unread = \App\Models\Notification::where('user_id', $me->id)->whereNull('read_at')->count())
<div class="shell">
    <aside class="side offcanvas-lg offcanvas-start" tabindex="-1" id="menu" aria-label="Menu chính">
        <div class="d-flex justify-content-between align-items-start">
            <a class="brand" href="{{ route('dashboard') }}"><img class="brand-mark" src="/favicon.svg" alt="">Cánh Cam Ticket</a>
            <button type="button" class="btn-close d-lg-none mt-2" data-bs-dismiss="offcanvas" data-bs-target="#menu" aria-label="Đóng menu"></button>
        </div>
        <nav>
            @php($link = fn (string $route, string $text, string $match) => '<a href="'.e(route($route)).'"'.(request()->routeIs($match) ? ' aria-current="page"' : '').'>'.e($text).'</a>')
            @if($me->allows('tickets.view'))
                {!! $link('dashboard', 'Tổng quan', 'dashboard') !!}
                {!! $link('my-work', 'Việc của tôi', 'my-work') !!}
            @endif
            @if($me->allows('inbox.manage')) {!! $link('inbox.index', 'Hộp thư', 'inbox.*') !!} @endif
            @if($me->allows('tickets.view'))
                {!! $link('tickets.index', 'Ticket', 'tickets.*') !!}
                {!! $link('calendar', 'Lịch', 'calendar') !!}
            @endif
            @if($me->allows('directory.view')) {!! $link('customers.index', 'Khách hàng', 'customers.*') !!} @endif
            @if($me->allows('reports.view')) {!! $link('reports.index', 'Báo cáo', 'reports.*') !!} @endif
            @if($me->allows('admin.users') || $me->allows('admin.settings') || $me->allows('admin.audit'))
                <div class="group">Quản trị</div>
                @if($me->allows('admin.users'))
                    {!! $link('admin.users', 'Tài khoản', 'admin.users*') !!}
                    {!! $link('admin.teams', 'Nhóm', 'admin.teams') !!}
                    {!! $link('admin.roles', 'Vai trò và quyền', 'admin.roles') !!}
                @endif
                @if($me->allows('admin.settings'))
                    {!! $link('admin.sla', 'SLA và lịch làm', 'admin.sla') !!}
                    {!! $link('admin.catalog', 'Danh mục và mẫu', 'admin.catalog') !!}
                    {!! $link('admin.system', 'Tình trạng hệ thống', 'admin.system') !!}
                @endif
                @if($me->allows('admin.audit')) {!! $link('admin.audit', 'Nhật ký', 'admin.audit') !!} @endif
            @endif
        </nav>
    </aside>
    <div class="wrap">
        <div class="top">
            <button class="btn btn-outline-secondary text-nowrap flex-shrink-0 d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#menu" aria-controls="menu">Menu</button>
            @if($me->allows('tickets.view'))
                <form class="find" action="{{ route('tickets.index') }}" role="search">
                    <input type="hidden" name="view" value="all">
                    <input class="form-control" type="search" name="q" value="{{ request()->routeIs('tickets.index') ? request('q') : '' }}" placeholder="Tìm mã, tên miền, khách, email" aria-label="Tìm ticket">
                </form>
            @else
                <div class="flex-grow-1"></div>
            @endif
            <div class="ms-auto d-flex gap-2 align-items-center">
                @if($me->allows('tickets.create'))<a class="btn btn-primary d-none d-md-inline-block" href="{{ route('tickets.create') }}">Tạo ticket</a>@endif
                <a class="btn btn-outline-secondary text-nowrap" href="{{ route('notifications') }}" data-poll="{{ route('notifications.poll') }}"><span class="d-none d-sm-inline">Thông báo</span><span class="d-sm-none" aria-label="Thông báo">TB</span> <span class="count" @if(! $unread) hidden @endif>{{ $unread }}</span></a>
                <div class="dropdown">
                    <button class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><span class="d-none d-xl-inline">{{ $me->name }}</span><span class="d-xl-none">{{ \Illuminate\Support\Str::of($me->name)->explode(' ')->last() }}</span></button>
                    <div class="dropdown-menu dropdown-menu-end">
                        <a class="dropdown-item" href="{{ route('account.show') }}">Tài khoản và bảo mật</a>
                        @if($me->allows('tickets.create'))<a class="dropdown-item d-md-none" href="{{ route('tickets.create') }}">Tạo ticket</a>@endif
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
@else
<main class="login">
    <a class="d-flex align-items-center gap-2 mb-4 text-decoration-none text-reset fw-bold fs-5" href="{{ route('login') }}"><img class="brand-mark" src="/favicon.svg" alt="">Cánh Cam Ticket</a>
    <x-flash />
    {{ $slot }}
</main>
@endif
<script src="/assets/bootstrap.bundle.min.js"></script>
<script src="/assets/app.js?v={{ filemtime(public_path('assets/app.js')) }}"></script>
</body>
</html>
