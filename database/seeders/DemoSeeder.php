<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\DevGroup;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Dữ liệu giả để dùng thử. Không chạy được trên production. */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'CanhCam-Demo-2026';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder chỉ dùng cho môi trường thử.');
        }
        $password = config('ticketing.demo_password') ?: self::PASSWORD;
        $this->call(SetupSeeder::class);
        $group = DevGroup::pluck('id', 'code');
        User::create(['name' => 'Quản trị demo', 'email' => 'admin@canhcam.example', 'password' => $password, 'is_admin' => true]);
        $support = User::create(['name' => 'Support demo', 'email' => 'support@canhcam.example', 'password' => $password]);
        foreach (['An' => 'an', 'Bình' => 'binh'] as $name => $email) {
            User::create(['name' => $name, 'email' => "$email@canhcam.example", 'password' => $password, 'is_dev' => true]);
        }
        $day = fn (int $offset) => CarbonImmutable::parse(vn(now(), 'Y-m-d'))->addDays($offset)->format('Y-m-d');

        $customers = [
            ['Trường học Mẫu', 'https://truong.example.com', "CMS: https://truong.example.com/admin\nUser: demo\nMật khẩu: day-la-du-lieu-gia", [
                ["Form trang chủ và trang Liên hệ: khảo sát cấu hình đồng bộ qua CRM.\n\nTài liệu API: https://api.example.com/docs\n\n=> Phần này trước đó đồng bộ qua hệ thống cũ.", 'zalo', 'D', 'An', 3, 'doing', null, 'Đã đọc tài liệu API, cần thêm khóa kết nối.'],
                ['Đổi banner trang chủ theo hình khách gửi.', 'zalo', 'D', 'An', 5, 'new', null, null],
                ['Sửa số điện thoại ở chân trang.', 'email', 'D', 'An', -6, 'done', null, null],
                ['Cập nhật danh sách giảng viên theo tệp khách gửi.', 'zalo', 'D', 'An', 1, 'dev_done', null, 'Đã cập nhật, khách cần xóa cache trình duyệt.'],
            ], [['domain', 'truong.example.com', 12, 12], ['ssl', 'truong.example.com', 5, 12], ['maintenance', 'Gói bảo trì năm', 75, 12]]],
            ['Khách sạn Mẫu', 'https://khachsan.example.com', "Hosting: https://hosting.example.com\nUser: demo\nMật khẩu: day-la-du-lieu-gia", [
                ['Form đặt phòng không gửi được email xác nhận.', 'phone', 'F', 'Bình', -1, 'sent', null, null],
                ['Trang chi tiết phòng bị lệch hình trên điện thoại.', 'zalo', 'E', 'Châu', 2, 'new', 'ưu tiên', null],
            ], [['hosting', 'Gói Business 2', -3, 12]]],
            ['Logistics Mẫu', 'https://logistics.example.com', null, [
                ['Chuyển website sang máy chủ mới.', 'email', 'A', 'Dũng', 7, 'waiting', 'Đợi cấu hình HTTPS', null],
                ['Thêm ngôn ngữ tiếng Nhật cho trang giới thiệu.', 'email', null, null, null, 'new', null, null],
            ], [['domain', 'logistics.example.com', 200, 12]]],
        ];
        foreach ($customers as [$name, $url, $accounts, $tickets, $renewals]) {
            $customer = Customer::create(['name' => $name, 'website_url' => $url, 'accounts' => $accounts, 'contact_name' => 'Người liên hệ mẫu', 'phone' => '0900 000 000',
                'pm' => 'PM mẫu', 'account_manager' => 'Account mẫu', 'devs' => collect($tickets)->pluck(3)->filter()->unique()->join(', ')]);
            foreach ($tickets as $i => [$content, $source, $code, $assignee, $due, $status, $note, $devNote]) {
                $ticket = $customer->tickets()->make(['number' => $i + 1, 'content' => $content, 'source' => $source, 'received_on' => $day(-8 + $i), 'deadline' => $due === null ? null : $day($due),
                    'dev_group_id' => $code ? $group[$code] : null, 'assignee' => $assignee, 'report_note' => $note, 'dev_note' => $devNote, 'created_by' => $support->id]);
                $ticket->moveTo($status);
                if ($status === 'dev_done') {
                    $ticket->dev_done_by = $assignee;
                }
                $ticket->save();
                $ticket->logs()->create(['user_id' => $support->id, 'body' => 'Thêm yêu cầu', 'created_at' => now()]);
            }
            foreach ($renewals as [$kind, $label, $due, $cycle]) {
                $customer->renewals()->create(['kind' => $kind, 'label' => $label, 'expires_on' => $day($due), 'cycle_months' => $cycle]);
            }
        }
        $this->command?->info("Tài khoản mẫu: admin@canhcam.example, support@canhcam.example, dev an@canhcam.example. Mật khẩu: $password");
    }
}
