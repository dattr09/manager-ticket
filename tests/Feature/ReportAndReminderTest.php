<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Services\ReportService;
use Illuminate\Support\Facades\DB;
use Tests\TicketTestCase;

/** U20, U22. */
class ReportAndReminderTest extends TicketTestCase
{
    public function test_u20_hai_ban_xuat_khop_bo_loc_va_ban_khach_khong_co_du_lieu_noi_bo(): void
    {
        $ticket = $this->work($this->createTicket(['subject' => '=HYPERLINK("http://x")']));
        $this->command('wp', $ticket, 'notes', ['body' => 'Ghi chú mật nội bộ']);
        $input = ['from' => '2026-12-01', 'to' => '2026-12-31', 'customer' => (string) $ticket->customer_id];
        $this->actingAs($this->user('support'));
        $internal = $this->post('/reports/exports', $input + ['format' => 'internal'])->assertOk()->streamedContent();
        $client = $this->post('/reports/exports', $input + ['format' => 'client', 'previewed' => 1])->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $internal);
        preg_match_all('/CC-\d{6}-\d{6}/', $internal, $a);
        preg_match_all('/CC-\d{6}-\d{6}/', $client, $b);
        $this->assertEqualsCanonicalizing(array_unique($a[0]), array_unique($b[0]));
        foreach (['Ghi chú mật nội bộ', 'Kỹ thuật WordPress', 'corp.example.com', 'Giờ công'] as $secret) {
            $this->assertStringNotContainsString($secret, $client);
        }
        $this->assertStringContainsString("'=HYPERLINK", $internal, 'Ô bắt đầu bằng dấu bằng phải bị vô hiệu công thức');
    }

    public function test_so_lieu_bao_cao_doi_chieu_duoc_voi_danh_sach(): void
    {
        $ticket = $this->ready();
        $this->send($ticket);
        $this->command('support', $ticket, 'close', ['resolution_summary' => 'x', 'close_reason' => 'customer_confirmed', 'close_evidence' => 'x']);
        $this->actingAs($this->user('support'))->get('/reports?from=2026-12-01&to=2026-12-31')->assertOk()->assertSee('Ticket đóng trong kỳ');
        $this->assertSame("'+cmd", ReportService::csvCell('+cmd'));
        $this->assertSame("'@a", ReportService::csvCell('@a'));
    }

    public function test_u22_chay_nhac_hai_lan_khong_gui_lap(): void
    {
        $ticket = $this->createTicket();
        $this->assign($ticket, 'WP_LARAVEL', 'wp');
        $this->at('2026-12-14 10:10');
        $this->artisan('ticket:remind')->assertSuccessful();
        $count = Notification::count();
        $this->assertTrue(Notification::where('type', 'sla')->where('ticket_id', $ticket->id)->exists());
        $this->assertTrue(Notification::where('type', 'unaccepted')->where('ticket_id', $ticket->id)->exists());
        $this->artisan('ticket:remind')->assertSuccessful();
        $this->assertSame($count, Notification::count());
        $this->assertSame(0, Notification::where('type', 'sla')->where('ticket_id', $ticket->id)->where('title', 'like', '%75%')->count(), 'Chạy bù chỉ báo ngưỡng cao nhất');
    }

    public function test_u22_viec_ton_duoc_phat_khi_bat_lai(): void
    {
        config(['ticketing.mail.paused' => true]);
        $message = $this->send($this->createTicket(), 'ack');
        $this->assertSame('queued', $message->state);
        $this->travel(20)->minutes();
        $this->artisan('ticket:health')->assertFailed();
        config(['ticketing.mail.paused' => false]);
        $this->artisan('ticket:outbox')->assertSuccessful();
        $this->assertSame('sent', $message->fresh()->state);
        $this->assertSame(1, DB::table('mail_attempts')->where('message_id', $message->id)->count());
    }
}
