<x-layout title="Quên mật khẩu">
    <h1 class="mb-3">Quên mật khẩu</h1>
    <form method="post" action="{{ route('password.request') }}" class="d-grid gap-3">
        @csrf
        <x-f name="email" label="Email công việc" type="email" required autocomplete="username" autofocus />
        <button class="btn btn-primary">Gửi liên kết đặt mật khẩu</button>
        <a href="{{ route('login') }}">Quay lại đăng nhập</a>
    </form>
</x-layout>
