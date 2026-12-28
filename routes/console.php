<?php

use App\Models\Attachment;
use App\Models\Setting;
use App\Models\User;
use App\Services\AttachmentStore;
use App\Services\Audit;
use App\Services\ImageCleaner;
use App\Services\RenewalReminder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Artisan::command('ticket:create-admin {email} {--name=Quản trị viên}', function (string $email) {
    $password = $this->secret('Mật khẩu tạm (ít nhất 10 ký tự, có chữ và số)');
    $check = Validator::make(['email' => $email, 'password' => $password], ['email' => ['required', 'email', 'unique:users'], 'password' => ['required', 'min:10', 'regex:/[A-Za-z]/', 'regex:/\d/']]);
    if ($check->fails()) {
        $this->error(implode("\n", $check->errors()->all()));

        return 1;
    }
    $user = User::create(['name' => $this->option('name'), 'email' => strtolower($email), 'password' => $password, 'is_admin' => true, 'must_change_password' => true]);
    Audit::log('admin_created_cli', $user, [], $user->id);
    $this->info('Đã tạo quản trị viên. Lần đăng nhập đầu phải đổi mật khẩu.');
})->purpose('Tạo quản trị viên đầu tiên');

Artisan::command('ticket:remind', function (RenewalReminder $reminder) {
    if (config('ticketing.mail.paused')) {
        $this->info('Đang tạm dừng, không gửi nhắc.');

        return 0;
    }
    $count = $reminder->run();
    Setting::put('last_remind_at', vn(now(), 'Y-m-d H:i:s'));
    $this->info("Đã nhắc $count hạn.");
})->purpose('Gửi thư nhắc hạn bảo trì, hosting, domain, SSL');

Artisan::command('ticket:verify-files', function (AttachmentStore $store) {
    $total = $bad = 0;
    foreach (Attachment::lazyById(200) as $file) {
        $total++;
        $path = $store->path($file);
        if (! is_file($path) || hash_file('sha256', $path) !== $file->sha256) {
            $bad++;
            $this->error("Thiếu hoặc sai nội dung: tệp #{$file->id} của yêu cầu #{$file->ticket_id}");
        }
    }
    $this->info("Đã đối chiếu $total tệp, $bad tệp có vấn đề.");

    return $bad ? 1 : 0;
})->purpose('Đối chiếu tệp đính kèm với cơ sở dữ liệu, dùng sau khi phục hồi');

Artisan::command('ticket:clean-images', function (ImageCleaner $cleaner) {
    $done = $cleaner->cleanIfDue();
    $this->info($done === null ? 'Chưa tới hạn, lần dọn kế tiếp: '.vn($cleaner->nextAutoAt()).'.' : "Đã dọn {$done['count']} ảnh, ".mb_size($done['size']).'.');
})->purpose('Dọn ảnh cũ của yêu cầu đã phản hồi khách hoặc đã hủy');

// Gọi lệnh ngay trong tiến trình của cron, vì nhiều hosting chặn proc_open nên không mở được tiến trình con.
// Để trang Cài đặt biết cron có đang chạy hay không.
Schedule::call(fn () => Setting::put('last_schedule_at', vn(now(), 'Y-m-d H:i:s')))->everyMinute();
// Chạy nhiều lần trong giờ làm để gửi bù khi máy chủ thư lỗi. Mỗi mốc của một hạn chỉ gửi một thư.
Schedule::call(fn () => Artisan::call('ticket:remind'))->name('ticket:remind')->hourly()->between('8:00', '17:30')->timezone(config('ticketing.timezone'))->withoutOverlapping(10);
// Mỗi giờ xem đã đủ 30 ngày kể từ lần dọn gần nhất chưa.
Schedule::call(fn () => Artisan::call('ticket:clean-images'))->name('ticket:clean-images')->hourly()->withoutOverlapping(30);
Schedule::call(fn () => Artisan::call('auth:clear-resets'))->name('auth:clear-resets')->daily();
