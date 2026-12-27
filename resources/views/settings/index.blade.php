<x-layout title="Cài đặt">
    <div class="page-head"><h1>Cài đặt</h1></div>
    <div class="stack form-page">
        <section class="sheet"><header><h2>Tài khoản team Support</h2><a href="{{ route('users.create') }}">Thêm tài khoản</a></header><div class="rows">
            @foreach($users as $u)<div class="d-flex justify-content-between gap-3"><div class="wrap"><a href="{{ route('users.edit', $u) }}">{{ $u->name }}</a><div class="small text-secondary">{{ $u->email }}</div></div><div class="text-end">@if($u->is_admin)<span class="st">Quản trị</span>@endif @unless($u->is_active)<span class="st st-off">Đã khóa</span>@endunless</div></div>@endforeach</div></section>
        <section class="sheet"><header><h2>Nhắc hạn và tin gửi dev</h2></header>
            <form method="post" action="{{ route('settings.save') }}" data-ajax>@csrf<div class="in d-grid gap-3">
                @if($mailOff)<div class="alert alert-warning mb-0">Máy chủ chưa cấu hình gửi email nên thư nhắc hạn chưa tới hộp thư. Các hạn vẫn hiện trên trang Yêu cầu và Nhắc hạn.</div>@endif
                <x-f name="reminder_emails" label="Email nhận nhắc hạn" type="textarea" rows="2" :value="$emails" hint="Cách nhau bằng dấu phẩy. Để trống thì gửi cho mọi tài khoản Support đang hoạt động." />
                <x-f name="report_greeting" label="Câu mở đầu tin gửi dev" required :value="$greeting" hint="{ngày} được thay bằng ngày hôm nay." />
                <p class="small text-secondary mb-0">Lần kiểm tra hạn gần nhất: {{ $lastRun ? vn($lastRun) : 'chưa chạy lần nào, hãy kiểm tra cron trên máy chủ' }}.</p>
            </div><footer class="in border-top"><button class="btn btn-primary">Lưu cài đặt</button></footer></form>
            <form method="post" action="{{ route('settings.test-mail') }}" class="in border-top">@csrf<button class="btn btn-outline-secondary">Gửi thư thử cho tôi</button></form></section>
        <section class="sheet"><header><h2>Dung lượng ảnh</h2><strong class="num">{{ mb_size($images['size']) }}, {{ $images['count'] }} ảnh</strong></header><div class="in d-grid gap-3">
            <p class="mb-0">Ảnh quá {{ config('ticketing.attachments.image_days') }} ngày của yêu cầu đã phản hồi khách hoặc đã hủy được dọn tự động. Ảnh của yêu cầu đang mở luôn được giữ.</p>
            @if($cleanable[0]['count'])
            <form method="post" action="{{ route('settings.clean-images') }}" data-ajax data-confirm="Dọn ảnh đã chọn? Xóa rồi không lấy lại được." class="d-flex flex-wrap gap-2 align-items-end">@csrf
                <x-f name="older_than" label="Dọn ngay, chỉ của yêu cầu đã đóng" type="select" value="0" :options="$cleanable->filter(fn ($c) => $c['count'])->map(fn ($c) => $c['name'].' ('.$c['count'].' ảnh, '.mb_size($c['size']).')')" />
                <button class="btn btn-outline-danger">Dọn ảnh</button></form>
            @else<p class="mb-0 text-secondary">Hiện chưa có ảnh nào dọn được.</p>@endif
        </div></section>
        <section class="sheet"><header><h2>Mảng dev</h2></header><div class="rows">
            @foreach([...$groups, new \App\Models\DevGroup(['is_active' => true])] as $g)
            <form method="post" action="{{ route('settings.group', $g->exists ? $g : null) }}" data-ajax class="d-flex flex-wrap gap-2 align-items-center">@csrf
                <input class="form-control group-code" name="code" required maxlength="5" value="{{ $g->code }}" placeholder="Mã" aria-label="Chữ cái của mảng"><input class="form-control group-name" name="name" required maxlength="100" value="{{ $g->name }}" placeholder="Tên mảng mới" aria-label="Tên mảng">
                @if($g->exists)<x-f name="is_active" label="Đang dùng" type="checkbox" :value="$g->is_active" />@else<input type="hidden" name="is_active" value="1">@endif
                <button class="btn btn-outline-secondary">{{ $g->exists ? 'Lưu' : 'Thêm mảng' }}</button></form>
            @endforeach</div></section>
        <section class="sheet"><header><h2>Nhật ký gần đây</h2></header><div class="rows">
            @php($names = ['login' => 'Đăng nhập', 'login_failed' => 'Đăng nhập sai', 'accounts_viewed' => 'Xem tài khoản khách', 'accounts_viewed_by_link' => 'Dev xem tài khoản qua link', 'accounts_saved' => 'Sửa tài khoản khách', 'dev_code_failed' => 'Nhập sai mã mở link', 'dev_code_changed' => 'Đổi mã mở link', 'share_link_changed' => 'Đổi link của khách', 'customer_saved' => 'Lưu khách hàng', 'renewal_saved' => 'Lưu hạn', 'renewal_extended' => 'Gia hạn', 'attachment_deleted' => 'Xóa tệp', 'images_cleaned' => 'Dọn ảnh', 'settings_saved' => 'Lưu cài đặt', 'group_saved' => 'Lưu mảng', 'user_saved' => 'Lưu tài khoản', 'password_changed' => 'Đổi mật khẩu', 'password_reset' => 'Đặt lại mật khẩu', 'mfa_enabled' => 'Bật xác thực hai lớp', 'mfa_disabled' => 'Tắt xác thực hai lớp', 'mfa_failed' => 'Sai mã xác thực hai lớp', 'mfa_reset_by_admin' => 'Đặt lại xác thực hai lớp', 'sessions_revoked' => 'Đăng xuất các phiên khác', 'admin_created_cli' => 'Tạo quản trị viên'])
            @php($customerNames = \App\Models\Customer::whereIn('id', $logs->where('subject_type', 'Customer')->pluck('subject_id'))->pluck('name', 'id'))
            @foreach($logs as $log)<div class="small d-flex flex-wrap justify-content-between gap-2"><span class="wrap">{{ $names[$log->action] ?? $log->action }}{{ $log->subject_type === 'Customer' ? ': '.($customerNames[$log->subject_id] ?? '#'.$log->subject_id) : '' }}</span><span class="text-secondary num">{{ $log->user?->name ?? 'Không đăng nhập' }} · {{ $log->ip ?? 'máy chủ' }} · {{ vn($log->created_at) }}</span></div>@endforeach</div></section>
    </div>
</x-layout>
