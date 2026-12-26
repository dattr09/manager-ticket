<x-layout title="Xác thực hai lớp">
    <h1 class="mb-3">Xác thực hai lớp</h1>
    <form method="post" action="{{ route('login.mfa') }}" class="d-grid gap-3">
        @csrf
        <x-f name="code" label="Mã 6 số trên ứng dụng xác thực" hint="Mất điện thoại thì nhập một mã khôi phục." required autocomplete="one-time-code" autofocus />
        <button class="btn btn-primary">Tiếp tục</button>
        <a href="{{ route('login') }}">Đăng nhập tài khoản khác</a>
    </form>
</x-layout>
