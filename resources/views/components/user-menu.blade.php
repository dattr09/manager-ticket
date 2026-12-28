@props(['me'])
<div class="dropdown">
    <button class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><span class="d-none d-xl-inline">{{ $me->name }}</span><span class="d-xl-none">{{ \Illuminate\Support\Str::of($me->name)->explode(' ')->last() }}</span></button>
    <div class="dropdown-menu dropdown-menu-end">
        <a class="dropdown-item" href="{{ route('account.show') }}">Tài khoản và bảo mật</a>
        <form method="post" action="{{ route('logout') }}" data-logout>@csrf<button class="dropdown-item">Đăng xuất</button></form>
    </div>
</div>
