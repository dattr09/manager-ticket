<x-layout title="Đặt mật khẩu">
    <h1 class="mb-3">Đặt mật khẩu</h1>
    <form method="post" action="{{ route('password.update') }}" class="d-grid gap-3">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-f name="email" label="Email công việc" type="email" :value="old('email', $email)" required autocomplete="username" />
        <x-f name="password" label="Mật khẩu mới" type="password" required hint="Ít nhất 10 ký tự, có chữ và số." autocomplete="new-password" />
        <x-f name="password_confirmation" label="Nhập lại mật khẩu mới" type="password" required autocomplete="new-password" />
        <button class="btn btn-primary">Đặt mật khẩu</button>
    </form>
</x-layout>
