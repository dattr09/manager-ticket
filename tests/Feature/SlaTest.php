<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Services\Sla\SlaService;
use Tests\TicketTestCase;

/** U12. */
class SlaTest extends TicketTestCase
{
    private function due(Ticket $ticket, string $type = 'resolution'): string
    {
        return vn($ticket->slaTargets()->where('type', $type)->latest('id')->first()->due_at, 'H:i d/m');
    }

    /** P1 mẫu có hạn xử lý 4 giờ làm việc. */
    private function p1(): Ticket
    {
        $this->at('2026-12-14 11:30');

        return $this->createTicket(['priority' => 'P1', 'priority_reason' => 'Ca kiểm thử']);
    }

    public function test_khoang_cho_duoc_phep_chi_tru_phan_trong_ca(): void
    {
        $ticket = $this->p1();
        $this->assertSame('16:30 14/12', $this->due($ticket));
        $this->at('2026-12-14 11:45');
        $this->command('support', $ticket, 'wait', ['reason' => 'ACCESS', 'waiting_for' => 'IT', 'request' => 'Quyền', 'remind_at' => '2026-12-14T14:00']);
        $this->at('2026-12-14 13:15');
        $this->command('support', $ticket, 'resume', ['evidence' => 'Đã có quyền', 'next_action' => 'Kiểm tra', 'next_action_at' => '2026-12-14T14:00']);
        $this->assertSame('17:00 14/12', $this->due($ticket));
        $this->assertSame('12:00 14/12', $this->due($ticket, 'first_response'), 'Phản hồi đầu không được tạm dừng');
    }

    public function test_ly_do_cho_khong_duoc_phep_giu_han(): void
    {
        $ticket = $this->p1();
        $this->at('2026-12-14 11:45');
        $this->command('support', $ticket, 'wait', ['reason' => 'VENDOR', 'waiting_for' => 'Nhà cung cấp', 'request' => 'Mã', 'remind_at' => '2026-12-14T14:00']);
        $this->at('2026-12-14 13:15');
        $this->command('support', $ticket, 'resume', ['evidence' => 'Đã có', 'next_action' => 'Kiểm tra', 'next_action_at' => '2026-12-14T14:00']);
        $this->assertSame('16:30 14/12', $this->due($ticket));
    }

    public function test_phan_hoi_dau_tinh_tu_gio_nhan_thu(): void
    {
        $this->at('2026-12-14 10:15');
        $ticket = $this->createTicket(['received_at' => '2026-12-14T09:00']);
        $this->at('2026-12-14 10:30');
        $this->send($ticket, 'ack');
        $target = $ticket->slaTargets()->where('type', 'first_response')->first();
        $this->assertSame('09:00', vn($target->started_at, 'H:i'));
        $this->assertSame('met', $target->state);
        $this->assertSame(5400, app(SlaService::class)->calculator($target->snapshot)->between($target->started_at, $target->met_at));
        $this->assertNotNull($target->breached_at, 'P2 có hạn 1 giờ nên phản hồi sau 90 phút là trễ');
    }

    public function test_chuyen_nhom_va_tra_sua_khong_dat_lai_dong_ho(): void
    {
        $ticket = $this->work($this->createTicket());
        $before = $this->due($ticket);
        $this->at('2026-12-14 09:40');
        $this->assign($ticket, 'INFRA', 'infra');
        $this->command('infra', $ticket, 'accept');
        $this->command('infra', $ticket, 'start');
        $this->submit($ticket, 'infra');
        $this->recordRun($ticket, $ticket->items[0]->id, 'fail');
        $this->command('tester', $ticket, 'fail-test', ['reason' => 'URL sai vẫn về trang chủ', 'reproduce' => 'Mở /khong-co']);
        $this->assertSame($before, $this->due($ticket));
        $this->assertSame(2, $ticket->slaTargets()->count());
    }

    public function test_khach_chua_co_chinh_sach_thi_khong_tao_sla(): void
    {
        $ticket = $this->createTicket(['domain' => 'corp.example.com']);
        $this->assertSame(0, $ticket->slaTargets()->count());
        $this->actingAs($this->user('support'))->get("/tickets/{$ticket->code}")->assertOk()->assertSee('Chưa thiết lập SLA');
    }
}
