<x-layout title="Cài đặt">
    <div class="page-head"><h1>Cài đặt</h1></div>
    <div class="stack form-page">
        <section class="sheet"><header><h2>Tài khoản đăng nhập</h2><span class="d-flex flex-wrap gap-3"><a href="{{ route('users.create') }}">Thêm Support</a><a href="{{ route('users.create', ['role' => 'dev']) }}">Thêm dev</a></span></header><div class="rows">
            @foreach($users as $u)<div class="d-flex justify-content-between gap-3"><div class="wrap"><a href="{{ route('users.edit', $u) }}">{{ $u->name }}</a><div class="small text-secondary">{{ $u->email }}</div></div><div class="text-end">@if($u->is_admin)<span class="st">Quản trị</span>@elseif($u->is_dev)<span class="st st-active">Dev</span>@endif @unless($u->is_active)<span class="st st-off">Đã khóa</span>@endunless</div></div>@endforeach</div></section>
        <section class="sheet"><header><h2>Giới hạn trong mạng nội bộ</h2><span @class(['st', 'st-off' => ! $ipLimited])>{{ $ipLimited ? 'Đang bật' : 'Đang tắt' }}</span></header>
            <form method="post" action="{{ route('settings.ips') }}" data-ajax>@csrf<div class="in d-grid gap-3">
                @unless(config('ticketing.ip_check'))<div class="alert alert-warning mb-0">Danh sách này đang bị bỏ qua vì tệp .env đặt TICKET_IP_CHECK=false.</div>@endunless
                @if($behindProxy)<div class="alert alert-warning mb-0">Website đang chạy sau Cloudflare hoặc proxy nên chưa thấy IP thật của người mở. Cần cấu hình máy chủ nhận IP thật thì mới giới hạn được.</div>@endif
                <x-f name="allowed_ips" label="IP được phép mở website" type="textarea" rows="4" class="mono" spellcheck="false" maxlength="5000" :value="$allowedIps" :placeholder="$suggestIp.' # Văn phòng'" hint="Mỗi dòng một địa chỉ hoặc một dải như 203.0.113.0/24, ghi chú sau dấu #. Để trống thì không giới hạn." />
                <p class="small mb-0">IP bạn đang dùng: <strong class="num">{{ $myIp }}</strong>@if($suggestIp !== $myIp). Nên thêm cả dải của mạng: <strong class="num">{{ $suggestIp }}</strong>@endif</p>
                <p class="small text-secondary mb-0">Áp dụng cho cả team Support và dev. Ai làm ngoài văn phòng thì cần thêm IP của họ, hoặc dùng VPN của công ty.</p>
            </div><footer class="in border-top"><button class="btn btn-primary">Lưu danh sách IP</button></footer></form></section>
        <section class="sheet"><header><h2>Nhắc hạn và tin gửi dev</h2></header>
            <form method="post" action="{{ route('settings.save') }}" data-ajax>@csrf<div class="in d-grid gap-3">
                @if($mailOff)<div class="alert alert-warning mb-0">Máy chủ chưa cấu hình gửi email nên thư nhắc hạn chưa tới hộp thư. Các hạn vẫn hiện trên trang Nhắc hạn.</div>@endif
                <x-f name="reminder_emails" label="Email nhận nhắc hạn" type="textarea" rows="2" :value="$emails" hint="Cách nhau bằng dấu phẩy. Để trống thì gửi cho mọi tài khoản Support đang hoạt động." />
                <x-f name="report_greeting" label="Câu mở đầu tin gửi dev" required :value="$greeting" hint="{ngày} được thay bằng ngày hôm nay." />
                <p class="small text-secondary mb-0">Lần kiểm tra hạn gần nhất: {{ $lastRun ? vn($lastRun) : 'chưa có' }}. Hệ thống kiểm tra mỗi giờ, từ 8:00 đến 17:30.</p>
                @if($scheduled)<p class="small text-secondary mb-0">Lịch chạy nền: đang hoạt động.</p>@else<div class="alert alert-warning mb-0">Lịch chạy nền chưa hoạt động nên nhắc hạn và dọn ảnh không tự chạy. Nếu máy chủ vừa bật, chờ một phút rồi tải lại trang. Nếu vẫn vậy, hãy kiểm tra cron.</div>@endif
            </div><footer class="in border-top"><button class="btn btn-primary">Lưu cài đặt</button></footer></form>
            <form method="post" action="{{ route('settings.test-mail') }}" class="in border-top">@csrf<button class="btn btn-outline-secondary">Gửi thư thử cho tôi</button></form></section>
        <section class="sheet"><header><h2>Dung lượng ảnh</h2><strong class="num">{{ mb_size($images['size']) }}, {{ $images['count'] }} ảnh</strong></header><div class="in d-grid gap-3">
            @php($days = config('ticketing.attachments.image_days'))
            <dl class="facts facts-wide"><dt>Dọn được ngay</dt><dd class="num">{{ $cleanable['count'] }} ảnh, {{ mb_size($cleanable['size']) }}</dd>
                <dt>Chưa đủ {{ $days }} ngày</dt><dd class="num">{{ $closed['count'] - $cleanable['count'] }} ảnh, {{ mb_size($closed['size'] - $cleanable['size']) }}</dd>
                <dt>Yêu cầu đang mở</dt><dd class="num">{{ $images['count'] - $closed['count'] }} ảnh, {{ mb_size($images['size'] - $closed['size']) }}</dd>
                <dt>Lần dọn gần nhất</dt><dd class="num">{{ vn($lastClean, empty: 'Chưa có') }}</dd>
                <dt>Tự động dọn vào</dt><dd class="num">{{ vn($nextClean, 'd/m/Y') }}</dd></dl>
            <form method="post" action="{{ route('settings.clean-images') }}" data-ajax data-confirm="Xóa {{ $cleanable['count'] }} ảnh ({{ mb_size($cleanable['size']) }}) tải lên quá {{ $days }} ngày? Xóa rồi không lấy lại được.">@csrf
                <button class="btn btn-outline-danger" @disabled(! $cleanable['count'])>Dọn {{ $cleanable['count'] }} ảnh ngay</button></form>
            <p class="small text-secondary mb-0">Chỉ xóa ảnh tải lên quá {{ $days }} ngày của yêu cầu đã phản hồi khách hoặc đã hủy. Tự động dọn sau {{ config('ticketing.attachments.image_cycle_days') }} ngày kể từ lần dọn gần nhất, kể cả lần dọn tay.</p>
        </div></section>
        <section class="sheet"><header><h2>Mảng dev</h2></header><div class="rows">
            @foreach([...$groups, new \App\Models\DevGroup(['is_active' => true])] as $g)
            <form method="post" action="{{ route('settings.group', $g->exists ? $g : null) }}" data-ajax class="d-flex flex-wrap gap-2 align-items-center">@csrf
                <input class="form-control group-code" name="code" required maxlength="5" value="{{ $g->code }}" placeholder="Mã" aria-label="Chữ cái của mảng"><input class="form-control group-name" name="name" required maxlength="100" value="{{ $g->name }}" placeholder="Tên mảng mới" aria-label="Tên mảng">
                @if($g->exists)<x-f name="is_active" label="Đang dùng" type="checkbox" :value="$g->is_active" />@else<input type="hidden" name="is_active" value="1">@endif
                <button class="btn btn-outline-secondary">{{ $g->exists ? 'Lưu' : 'Thêm mảng' }}</button></form>
            @endforeach</div></section>
        <section class="sheet"><header><h2>Nhật ký gần đây</h2></header><div class="rows">
            @php($names = ['login' => 'Đăng nhập', 'login_failed' => 'Đăng nhập sai', 'accounts_viewed' => 'Xem tài khoản khách', 'accounts_viewed_by_dev' => 'Dev xem tài khoản khách', 'accounts_viewed_by_link' => 'Dev xem tài khoản qua link', 'accounts_saved' => 'Sửa tài khoản khách', 'dev_code_failed' => 'Nhập sai mã mở link', 'dev_code_changed' => 'Đổi mã mở link', 'share_link_changed' => 'Đổi link của khách', 'customer_saved' => 'Lưu khách hàng', 'renewal_saved' => 'Lưu hạn', 'renewal_extended' => 'Gia hạn', 'attachment_deleted' => 'Xóa tệp', 'images_cleaned' => 'Dọn ảnh', 'settings_saved' => 'Lưu cài đặt', 'allowed_ips_saved' => 'Đổi danh sách IP được phép', 'group_saved' => 'Lưu mảng', 'user_saved' => 'Lưu tài khoản', 'password_changed' => 'Đổi mật khẩu', 'password_reset' => 'Đặt lại mật khẩu', 'mfa_enabled' => 'Bật xác thực hai lớp', 'mfa_disabled' => 'Tắt xác thực hai lớp', 'mfa_failed' => 'Sai mã xác thực hai lớp', 'mfa_reset_by_admin' => 'Đặt lại xác thực hai lớp', 'sessions_revoked' => 'Đăng xuất các phiên khác', 'admin_created_cli' => 'Tạo quản trị viên'])
            @php($customerNames = \App\Models\Customer::whereIn('id', $logs->where('subject_type', 'Customer')->pluck('subject_id'))->pluck('name', 'id'))
            @foreach($logs as $log)<div class="small d-flex flex-wrap justify-content-between gap-2"><span class="wrap">{{ $names[$log->action] ?? $log->action }}{{ $log->subject_type === 'Customer' ? ': '.($customerNames[$log->subject_id] ?? '#'.$log->subject_id) : '' }}</span><span class="text-secondary num">{{ $log->user?->name ?? 'Không đăng nhập' }} · {{ $log->ip ?? 'máy chủ' }} · {{ vn($log->created_at) }}</span></div>@endforeach</div></section>
    </div>
</x-layout>
