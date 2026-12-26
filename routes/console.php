<?php

use App\Jobs\DeliverMail;
use App\Models\Attachment;
use App\Models\OutboxEntry;
use App\Models\User;
use App\Services\AttachmentStore;
use App\Services\Audit;
use App\Services\Mail\MailDelivery;
use App\Services\ReminderService;
use App\Services\SystemHealth;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Artisan::command('ticket:create-admin {email} {--name=Quản trị viên}', function (string $email) {
    $password = $this->secret('Mật khẩu tạm (ít nhất 10 ký tự, có chữ và số)');
    $check = Validator::make(['email' => $email, 'password' => $password], ['email' => ['required', 'email', 'unique:users'], 'password' => ['required', 'min:10', 'regex:/[A-Za-z]/', 'regex:/\d/']]);
    if ($check->fails()) {
        $this->error(implode("\n", $check->errors()->all()));

        return 1;
    }
    DB::transaction(function () use ($email, $password) {
        $user = User::create(['name' => $this->option('name'), 'email' => strtolower($email), 'password' => $password, 'must_change_password' => true, 'email_verified_at' => now()]);
        $user->syncRoles(['admin']);
        Audit::log('admin_created_cli', $user, [], $user->id);
    });
    $this->info('Đã tạo quản trị viên. Đăng nhập để đổi mật khẩu và bật xác thực hai lớp.');
})->purpose('Tạo quản trị viên đầu tiên');

Artisan::command('ticket:remind', function (ReminderService $reminders) {
    SystemHealth::beat('scheduler');
    // Bản phục hồi hoặc diễn tập không phát nhắc lại.
    if (config('ticketing.mail.paused')) {
        $this->info('Đang tạm dừng, không gửi nhắc.');

        return 0;
    }
    $this->info($reminders->run().' thông báo mới.');
})->purpose('Tính lại SLA và nhắc các mốc đến hạn');

Artisan::command('ticket:outbox', function (MailDelivery $delivery) {
    $stuck = $delivery->releaseStuck();
    if (! config('ticketing.mail.paused')) {
        // Quét bù: tác vụ bị mất khỏi hàng đợi vẫn được phát, khóa trong outbox chặn phát trùng.
        OutboxEntry::where('state', 'pending')->where('available_at', '<=', now())->orderBy('id')->limit(100)->pluck('id')->each(fn ($id) => DeliverMail::dispatch($id));
    }
    $this->info("$stuck thư chuyển sang chưa rõ kết quả.");
})->purpose('Đưa thư đến hạn vào hàng đợi và phát hiện thư bị treo');

Artisan::command('ticket:health', function (SystemHealth $health) {
    $bad = 0;
    foreach ($health->checks() as $check) {
        $this->line(($check['ok'] ? '[OK]  ' : '[LỖI] ')."{$check['name']}: {$check['detail']}");
        if (! $check['ok']) {
            $bad++;
            Log::warning("Kiểm tra hệ thống: {$check['name']} - {$check['detail']}");
        }
    }

    return $bad ? 1 : 0;
})->purpose('Kiểm tra sức khỏe, trả mã lỗi khác 0 khi có vấn đề');

Artisan::command('ticket:heartbeat {name}', fn (string $name) => SystemHealth::beat($name))->purpose('Ghi nhận một tác vụ bên ngoài vừa chạy xong, ví dụ backup');

Artisan::command('ticket:verify-files', function (AttachmentStore $store) {
    $total = $bad = 0;
    foreach (Attachment::lazyById(200) as $file) {
        $total++;
        $path = $store->path($file);
        if (! is_file($path) || hash_file('sha256', $path) !== $file->sha256) {
            $bad++;
            $this->error("Thiếu hoặc sai nội dung: tệp #{$file->id} của ticket #{$file->ticket_id}");
        }
    }
    $this->info("Đã đối chiếu $total tệp, $bad tệp có vấn đề.");

    return $bad ? 1 : 0;
})->purpose('Đối chiếu tệp đính kèm với cơ sở dữ liệu, dùng sau khi phục hồi');

Artisan::command('ticket:prune', function () {
    $keys = DB::table('idempotency_keys')->where('created_at', '<', now()->subDays(7))->delete();
    $read = DB::table('notifications')->whereNotNull('read_at')->where('created_at', '<', now()->subDays(180))->whereNull('dedupe_key')->delete();
    $this->info("Đã dọn $keys khóa lệnh và $read thông báo cũ.");
})->purpose('Dọn khóa chống gửi lặp và thông báo cũ');

Schedule::command('ticket:remind')->everyMinute()->withoutOverlapping(10);
Schedule::command('ticket:outbox')->everyMinute()->withoutOverlapping(10);
Schedule::command('ticket:health')->hourly();
Schedule::command('ticket:prune')->dailyAt('19:30');
Schedule::command('auth:clear-resets')->daily();
// Hosting chỉ có cron: đặt QUEUE_VIA_CRON=true để scheduler chạy worker ngắn mỗi phút.
Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping(2)->runInBackground()->when(fn () => (bool) config('queue.via_cron'));
