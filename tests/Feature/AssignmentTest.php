<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Team;
use Tests\TicketTestCase;

/** U04, U05, U06, U07. */
class AssignmentTest extends TicketTestCase
{
    public function test_u04_du_bay_nhom_va_tu_choi_nguoi_khong_hop_le(): void
    {
        $this->assertSame(7, Team::count());
        $ticket = $this->createTicket();
        $this->assign($ticket, 'DESIGN', 'wp', status: 422);
        $this->user('wp')->update(['is_active' => false]);
        $this->assign($ticket, 'WP_LARAVEL', 'wp', status: 422);
        $this->assertSame('NEW', $ticket->status->value);
        $this->assertSame(0, $ticket->assignments()->count());
    }

    public function test_u05_mot_lan_bam_tao_mot_luot_giao_mot_thong_bao_mot_thu(): void
    {
        $ticket = $this->createTicket();
        $data = ['is_urgent' => true, 'urgent_reason' => 'Mất đơn hàng', '_idem' => 'giao-1'];
        $version = $ticket->version;
        $this->assign($ticket, 'WP_LARAVEL', 'wp', $data);
        $this->assign($ticket, 'WP_LARAVEL', 'wp', $data + ['expected_version' => $version]);
        $this->assertSame('ASSIGNED', $ticket->status->value);
        $this->assertSame(1, $ticket->assignments()->count());
        $this->assertSame(1, Notification::where('user_id', $this->user('wp')->id)->where('ticket_id', $ticket->id)->count());
        $mails = $ticket->messages()->where('kind', 'assignment')->get();
        $this->assertCount(1, $mails);
        $this->assertSame(['wp@canhcam.example'], $mails[0]->to);
        $this->assertSame('sent', $mails[0]->state);
        $this->assertStringContainsString('Mất đơn hàng', $ticket->events()->where('type', 'assigned')->first()->summary);
        $this->assertNull($ticket->first_response_at, 'Thư giao nội bộ không phải phản hồi khách');
    }

    public function test_u06_lenh_dung_phien_ban_cu_bi_bao_xung_dot(): void
    {
        $ticket = $this->createTicket();
        $version = $ticket->version;
        $this->assign($ticket, 'WP_LARAVEL', 'wp');
        $this->assign($ticket, 'INFRA', 'infra', ['expected_version' => $version], 409);
        $this->assertSame($this->user('wp')->id, $ticket->assignee_id);
        $this->assertSame(1, $ticket->assignments()->whereNull('ended_at')->count());
    }

    public function test_u07_nguoi_cu_khong_nhan_duoc_sau_khi_chuyen(): void
    {
        $ticket = $this->createTicket();
        $this->assign($ticket, 'WP_LARAVEL', 'wp');
        $old = $ticket->currentAssignment->id;
        $this->command('support', $ticket, 'participants', ['user_id' => $this->user('wp')->id, 'can_work' => true]);
        $this->assign($ticket, 'INFRA', 'infra');
        $this->command('wp', $ticket, 'accept', ['assignment_id' => $old], 403);
        $this->command('infra', $ticket, 'accept', ['assignment_id' => $old], 409);
        $this->command('infra', $ticket, 'accept');
        $this->assertSame('ACCEPTED', $ticket->status->value);
        $this->assertSame(2, $ticket->assignments()->count());
        $this->actingAs($this->user('wp'))->get("/tickets/{$ticket->code}?assignment=$old")->assertOk()->assertSee('đã kết thúc');
    }

    public function test_tra_lai_ve_hang_cho_va_bat_buoc_co_ly_do(): void
    {
        $ticket = $this->createTicket();
        $this->assign($ticket, 'WP_LARAVEL', 'wp');
        $this->command('wp', $ticket, 'return', [], 422);
        $this->command('wp', $ticket, 'return', ['reason' => 'Lỗi thuộc máy chủ']);
        $this->assertSame(['NEW', null], [$ticket->status->value, $ticket->assignee_id]);
        $this->assertTrue(Notification::where('user_id', $this->user('support')->id)->where('type', 'returned')->exists());
    }

    public function test_khong_gui_email_thi_can_ly_do(): void
    {
        $ticket = $this->createTicket();
        $this->assign($ticket, 'WP_LARAVEL', 'wp', ['notify_email' => false], 422);
        $this->assign($ticket, 'WP_LARAVEL', 'wp', ['notify_email' => false, 'no_email_reason' => 'Đã gọi trực tiếp']);
        $this->assertSame(0, $ticket->messages()->count());
    }

    public function test_lenh_sai_buoc_bi_tu_choi(): void
    {
        $ticket = $this->createTicket();
        $this->command('support', $ticket, 'close', ['resolution_summary' => 'x', 'close_reason' => 'customer_confirmed', 'close_evidence' => 'x'], 409);
        $this->command('support', $ticket, 'pass-test', [], 409);
    }
}
