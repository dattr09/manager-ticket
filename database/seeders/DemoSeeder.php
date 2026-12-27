<?php

namespace Database\Seeders;

use App\Actions\Tickets\CreateTicket;
use App\Actions\Tickets\TicketCommandBus;
use App\Models\BusinessCalendar;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerAccess;
use App\Models\Mailbox;
use App\Models\SlaPolicy;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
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
        $this->call(CatalogSeeder::class);
        $teams = Team::all()->keyBy('code');
        $user = function (string $name, string $email, array $roles, array $teamCodes = [], bool $lead = false, bool $all = false) use ($teams, $password) {
            $user = User::create(['name' => $name, 'email' => "$email@canhcam.example", 'password' => $password, 'all_customers' => $all, 'email_verified_at' => now()]);
            $user->syncRoles($roles);
            foreach ($teamCodes as $code) {
                $user->teams()->attach($teams[$code], ['is_lead' => $lead]);
            }

            return $user;
        };
        $user('Quản trị demo', 'admin', ['admin']);
        $support = $user('Support A', 'support', ['support', 'handler'], ['SUPPORT']);
        $limited = $user('Support B (chỉ khách A)', 'support.b', ['support'], ['SUPPORT']);
        $lead = $user('Trưởng nhóm PM', 'pm', ['lead'], ['PM_TECH', 'INFRA', 'WP_LARAVEL', 'DOTNET_FE', 'DOTNET_BE', 'DESIGN'], true, true);
        $infra = $user('Kỹ thuật Hạ tầng', 'infra', ['handler'], ['INFRA']);
        $wp = $user('Kỹ thuật WordPress', 'wp', ['handler'], ['WP_LARAVEL']);
        $user('Kỹ thuật FE .NET', 'fe', ['handler'], ['DOTNET_FE']);
        $user('Kỹ thuật BE .NET', 'be', ['handler'], ['DOTNET_BE']);
        $user('Designer', 'design', ['handler'], ['DESIGN']);
        $tester = $user('Người kiểm thử', 'tester', ['tester']);
        $user('Người xem báo cáo', 'report', ['reporter'], [], false, true);
        foreach (['INFRA' => $infra, 'WP_LARAVEL' => $wp] as $code => $member) {
            $teams[$code]->update(['default_assignee_id' => $member->id]);
        }

        Mailbox::create(['address' => 'support@canhcam.example', 'name' => 'Hộp thư Support']);
        $hours = fn (array $h) => array_map(fn ($x) => $x === null ? null : (int) ($x * 3600), $h);
        $policy = SlaPolicy::create([
            'name' => 'SLA minh họa', 'calendar_id' => BusinessCalendar::first()->id, 'approved_by' => $lead->id, 'approved_at' => now(),
            'targets' => ['P1' => $hours(['first_response' => 0.5, 'resolution' => 4, 'eta' => null]), 'P2' => $hours(['first_response' => 1, 'resolution' => 8, 'eta' => null]), 'P3' => $hours(['first_response' => 4, 'resolution' => 24, 'eta' => null]), 'P4' => $hours(['first_response' => 8, 'resolution' => null, 'eta' => 40])],
            'pause_reasons' => ['first_response' => [], 'resolution' => ['CUSTOMER', 'ACCESS', 'APPROVAL', 'WINDOW'], 'eta' => ['CUSTOMER']],
        ]);

        $sites = [];
        foreach ([['CTA', 'Công ty A', 'shop.example.com', 'WooCommerce', 'WP_LARAVEL', $policy->id], ['CTB', 'Công ty B', 'corp.example.com', '.NET', 'DOTNET_FE', null], ['CTC', 'Công ty C', 'news.example.com', 'WordPress', 'INFRA', null]] as [$code, $name, $domain, $platform, $team, $sla]) {
            $customer = Customer::create(['code' => $code, 'name' => $name, 'support_owner_id' => $support->id, 'sla_policy_id' => $sla]);
            $customer->contacts()->create(['name' => "Liên hệ $name", 'salutation' => 'anh Minh', 'email' => 'lienhe@'.strstr($domain, 'example'), 'verified_at' => now(), 'is_billing_approver' => true]);
            $customer->contacts()->create(['name' => 'IT hosting', 'email' => strtolower($code).'-it@hosting.example', 'verified_at' => now(), 'is_partner' => true]);
            $site = $customer->websites()->create(['name' => $domain, 'platform' => $platform, 'languages' => 'vi, en', 'production_url' => "https://$domain", 'staging_url' => "https://staging.$domain", 'default_team_id' => $teams[$team]->id]);
            $site->domains()->create(['domain' => $domain, 'kind' => 'primary']);
            $site->services()->create(['kind' => 'maintenance', 'contract_ref' => "HD-$code-2026", 'starts_on' => now()->subMonths(6), 'ends_on' => now()->addDays(20), 'scope' => 'Sửa lỗi, cập nhật nội dung nhỏ']);
            $sites[$code] = $site;
            CustomerAccess::create(['user_id' => $support->id, 'customer_id' => $customer->id, 'granted_by' => $lead->id]);
        }
        CustomerAccess::create(['user_id' => $limited->id, 'customer_id' => $sites['CTA']->customer_id, 'granted_by' => $lead->id]);

        $create = app(CreateTicket::class);
        $bus = app(TicketCommandBus::class);
        $categories = Category::pluck('id', 'code');
        $make = fn (string $site, string $category, string $subject, string $description, string $impact, string $urgency, int $minutesAgo, array $extra = []) => Ticket::where('code', $create->run($support, [
            'website_id' => $sites[$site]->id, 'customer_id' => $sites[$site]->customer_id, 'environment' => 'production', 'source' => 'email', 'sender_name' => 'Anh Minh', 'sender_email' => $sites[$site]->customer->contacts()->first()->email,
            'subject' => $subject, 'description' => $description, 'received_at' => vn_input(now()->subMinutes($minutesAgo)), 'category_id' => $categories[$category], 'impact' => $impact, 'urgency' => $urgency,
            'priority' => CreateTicket::suggestPriority($impact, $urgency), 'scope_status' => 'maintenance', 'next_action' => 'Phân công và cập nhật khách', 'next_action_at' => vn_input(now()->addHours(2)),
        ] + $extra, null)['ticket_code'])->firstOrFail();
        $assign = fn (Ticket $t, string $team, User $to, string $handover) => $bus->run('assign', $support, $t, ['expected_version' => $t->version, 'team_code' => $team, 'assignee_id' => $to->id, 'notify_email' => true, 'handover' => $handover]);

        $a = $make('CTA', 'W01', 'Sau đổi domain, trang chủ vào được nhưng trang con 404', "Trang chủ vào được.\nTrang /san-pham và /lien-he báo 404. Không vào được WP Admin.", 'feature', 'now', 25, ['tags' => '404, migration', 'details' => ['url' => 'https://shop.example.com/san-pham', 'since' => 'Sáng nay sau khi đổi domain']]);
        $assign($a, 'INFRA', $infra, 'Đã kiểm tra trang chủ và hai URL con. Nhờ đối chiếu domain mapping và rewrite của host mới.');
        $bus->run('accept', $infra, $a->refresh(), ['expected_version' => $a->version]);
        $bus->run('start', $infra, $a->refresh(), ['expected_version' => $a->version]);

        $make('CTB', 'N01', 'Form tiếng Đức, redirect URL cũ và banner mới', 'Khách gửi ba yêu cầu trong một thư, giữ số thứ tự 1 đến 3.', 'feature', 'workaround', 90, ['tags' => 'form, redirect', 'items' => [
            ['title' => 'Form tiếng Đức sai nhãn nút đặt lại', 'source_no' => '1', 'acceptance_criteria' => 'Nhãn, trường bắt buộc và nút đặt lại đúng ở bản DE và EN'],
            ['title' => 'Redirect URL cũ', 'source_no' => '2', 'acceptance_criteria' => 'URL cũ về đúng đích, phân trang giữ nguyên'], ['title' => 'Banner mới', 'source_no' => '3', 'acceptance_criteria' => 'Theo mẫu được duyệt'],
        ]]);

        $c = $make('CTC', 'H01', 'Di dời hosting', 'Di dời website sang máy chủ mới trong tuần tới.', 'site', 'schedulable', 300, ['tags' => 'migration']);
        $assign($c, 'INFRA', $infra, 'Cần xác nhận đơn vị quản lý DNS trước khi chốt giờ.');
        $bus->run('accept', $infra, $c->refresh(), ['expected_version' => $c->version]);
        $bus->run('wait', $support, $c->refresh(), ['expected_version' => $c->version, 'reason' => 'ACCESS', 'waiting_for' => 'IT của khách', 'request' => 'Quyền quản trị DNS hoặc người cập nhật bản ghi', 'remind_at' => vn_input(now()->addHours(4))]);
        $this->command?->info('Tài khoản mẫu: admin, support, support.b, pm, infra, wp, fe, be, design, tester, report @canhcam.example. Mật khẩu: '.$password);
    }
}
