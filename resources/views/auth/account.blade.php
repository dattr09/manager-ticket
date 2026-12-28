<x-layout title="Tài khoản và bảo mật">
    <div class="page-head"><h1>Tài khoản và bảo mật</h1></div>
    @if(session('recovery_codes'))
        <div class="alert alert-warning"><strong>Lưu 8 mã khôi phục này ngay.</strong> Mỗi mã dùng được một lần khi mất điện thoại và chỉ hiển thị lần này.
            <pre class="num mb-0 mt-2">{{ implode("\n", session('recovery_codes')) }}</pre></div>
    @endif
    <div class="row g-3">
        <div class="col-lg-6"><section class="sheet"><header><h2>Đổi mật khẩu</h2></header>
            <form method="post" action="{{ route('account.password') }}" class="in d-grid gap-3">@csrf
                <x-f name="current_password" label="Mật khẩu hiện tại" type="password" required autocomplete="current-password" />
                <x-f name="password" label="Mật khẩu mới" type="password" required hint="Ít nhất 10 ký tự, có chữ và số." autocomplete="new-password" />
                <x-f name="password_confirmation" label="Nhập lại mật khẩu mới" type="password" required autocomplete="new-password" />
                <div><button class="btn btn-primary">Đổi mật khẩu</button></div>
            </form></section></div>
        <div class="col-lg-6 stack">@unless($user->is_dev)<section class="sheet"><header><h2>Xác thực hai lớp</h2><span class="st {{ $user->mfa_confirmed_at ? 'st-done' : 'st-wait' }}">{{ $user->mfa_confirmed_at ? 'Đang bật' : 'Chưa bật' }}</span></header>
            <div class="in">
            @if($user->mfa_confirmed_at)
                @unless($user->needsMfa())
                    <form method="post" action="{{ route('account.mfa.disable') }}" class="d-grid gap-3">@csrf<x-f name="current_password" label="Mật khẩu hiện tại" type="password" required /><div><button class="btn btn-outline-secondary">Tắt xác thực hai lớp</button></div></form>
                @else <p class="mb-0">Hệ thống bắt buộc bật. Đổi điện thoại thì nhờ quản trị viên khác đặt lại.</p> @endunless
            @elseif($qr)
                <p>Quét mã bằng Google Authenticator, Microsoft Authenticator hoặc ứng dụng tương tự, rồi nhập mã 6 số.</p>
                <img src="{{ $qr }}" width="200" height="200" alt="Mã QR thiết lập xác thực hai lớp">
                <p class="small wrap">Không quét được thì nhập khóa: <code>{{ $user->mfa_secret }}</code></p>
                <form method="post" action="{{ route('account.mfa.confirm') }}" class="d-grid gap-3">@csrf<x-f name="code" label="Mã 6 số" required inputmode="numeric" autocomplete="one-time-code" /><div><button class="btn btn-primary">Bật xác thực hai lớp</button></div></form>
            @else
                <form method="post" action="{{ route('account.mfa.start') }}" class="d-grid gap-3">@csrf<x-f name="current_password" label="Mật khẩu hiện tại" type="password" required /><div><button class="btn btn-primary">Thiết lập xác thực hai lớp</button></div></form>
            @endif
            </div></section>@endunless
            <section class="sheet"><header><h2>Phiên đăng nhập</h2></header>
            <form method="post" action="{{ route('account.sessions') }}" class="in d-grid gap-3">@csrf<x-f name="current_password" label="Mật khẩu hiện tại" type="password" required /><div><button class="btn btn-outline-secondary">Đăng xuất các phiên khác</button></div></form></section>
        </div>
    </div>
</x-layout>
