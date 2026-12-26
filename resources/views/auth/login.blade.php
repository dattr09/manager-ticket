<x-layout title="Đăng nhập">
    <h1 class="mb-3">Đăng nhập</h1>
    <form method="post" action="{{ route('login') }}" class="d-grid gap-3">
        @csrf
        <x-f name="email" label="Email công việc" type="email" :value="old('email')" required autocomplete="username" autofocus />
        <x-f name="password" label="Mật khẩu" type="password" required autocomplete="current-password" />
        <button class="btn btn-primary">Đăng nhập</button>
        <a href="{{ route('password.request') }}">Quên mật khẩu</a>
    </form>
</x-layout>
