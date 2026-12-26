<?php

namespace App\Services;

use App\Models\OutboxEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class SystemHealth
{
    /** Ghi nhịp chạy. File backup do scripts/backup.sh báo qua lệnh ticket:heartbeat. */
    public static function beat(string $name): void
    {
        DB::table('heartbeats')->upsert([['name' => $name, 'last_run_at' => now()->format('Y-m-d H:i:s.u')]], ['name'], ['last_run_at']);
    }

    /** @return list<array{name: string, ok: bool, detail: string}> */
    public function checks(): array
    {
        $beats = DB::table('heartbeats')->pluck('last_run_at', 'name');
        $age = fn (string $name) => isset($beats[$name]) ? (int) CarbonImmutable::parse($beats[$name], 'UTC')->diffInMinutes(now()) : null;
        $row = fn (string $name, bool $ok, string $detail) => compact('name', 'ok', 'detail');
        $cron = $age('scheduler');
        $worker = $age('worker');
        $backup = $age('backup');
        $oldest = OutboxEntry::where('state', 'pending')->where('available_at', '<=', now())->min('available_at');
        $delay = $oldest ? (int) CarbonImmutable::parse($oldest, 'UTC')->diffInMinutes(now()) : 0;
        $oldestJob = DB::table('jobs')->min('available_at');
        $jobDelay = $oldestJob ? intdiv(max(0, now()->timestamp - $oldestJob), 60) : 0;
        $unknown = OutboxEntry::whereIn('state', ['failed', 'unknown'])->whereHas('message', fn ($q) => $q->whereIn('state', ['failed', 'unknown']))->count();
        $failed = DB::table('failed_jobs')->count();
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        return [
            $row('Lịch chạy định kỳ', $cron !== null && $cron <= 5, $cron === null ? 'Chưa chạy lần nào' : "Chạy cách đây $cron phút"),
            $row('Tiến trình xử lý nền', $worker !== null && $worker <= 10, $worker === null ? 'Chưa chạy lần nào' : "Hoạt động cách đây $worker phút"),
            $row('Hàng đợi thư', $delay <= 10, config('ticketing.mail.paused') ? 'Đang tạm dừng gửi thư theo cấu hình' : ($delay ? "Thư chờ lâu nhất $delay phút" : 'Không có thư tồn')),
            $row('Hàng đợi tác vụ', $jobDelay <= 10, $jobDelay ? "Tác vụ chờ lâu nhất $jobDelay phút" : 'Không có tác vụ tồn'),
            $row('Thư lỗi hoặc chưa rõ', $unknown === 0, "$unknown thư cần đối chiếu"),
            $row('Tác vụ nền lỗi', $failed === 0, "$failed tác vụ lỗi"),
            $row('Sao lưu', $backup !== null && $backup <= 26 * 60, $backup === null ? 'Chưa có bản sao lưu nào được ghi nhận' : 'Bản gần nhất cách đây '.hms($backup * 60)),
            $row('Dung lượng đĩa', ! $total || $free / $total > 0.1, $total ? 'Còn '.round($free / 1024 ** 3, 1).' GB' : 'Không đọc được'),
        ];
    }
}
