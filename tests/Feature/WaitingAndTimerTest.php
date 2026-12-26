<?php

namespace Tests\Feature;

use App\Models\WorkLog;
use Tests\TicketTestCase;

/** U08, U13. */
class WaitingAndTimerTest extends TicketTestCase
{
    public function test_u08_thu_tu_dong_khong_ket_thuc_cho(): void
    {
        $ticket = $this->work($this->createTicket());
        $this->command('wp', $ticket, 'wait', ['reason' => 'ACCESS', 'waiting_for' => 'IT của khách', 'request' => 'Quyền SSH', 'remind_at' => vn_input(now()->addDay())]);
        $auto = $this->inbound(['subject' => 'Automatic reply: Trang con 404'], $ticket, 'auto');
        $this->assertTrue($auto->is_auto);
        $this->assertSame('WAITING', $ticket->status->value);
        $this->assertNotNull($ticket->openWaiting()->first());
        $this->inbound([], $ticket, 'supplement');
        $this->assertSame('WAITING', $ticket->status->value, 'Thư thật cũng cần người xác minh');
        $this->command('support', $ticket, 'resume', ['evidence' => 'Đã nhận và thử quyền', 'next_action' => 'Kiểm tra host', 'next_action_at' => vn_input(now()->addHour())]);
        $this->assertSame('IN_PROGRESS', $ticket->status->value);
        $this->assertNull($ticket->openWaiting()->first());
    }

    public function test_u13_moi_nguoi_mot_bo_dem_va_cong_dung_nhieu_nguoi(): void
    {
        $a = $this->work($this->createTicket());
        $b = $this->createTicket();
        $this->assign($b, 'WP_LARAVEL', 'wp');
        $this->command('wp', $b, 'accept');
        $this->command('wp', $a, 'timer', ['work_kind' => 'fix']);
        $this->command('support', $a, 'timer', ['work_kind' => 'communication']);
        $this->travel(20)->minutes();
        $this->command('wp', $b, 'timer', ['work_kind' => 'fix'], 409);
        $this->command('wp', $b, 'timer', ['work_kind' => 'fix', 'switch' => true]);
        $this->travel(10)->minutes();
        foreach (WorkLog::whereNull('ended_at')->get() as $log) {
            $this->actingAs($log->user)->postJson("/work-logs/{$log->id}/stop")->assertOk();
        }
        $this->assertSame(50 * 60, (int) $a->workLogs()->sum('seconds'));
        $this->assertSame(10 * 60, (int) $b->workLogs()->sum('seconds'));
    }

    public function test_u13_nhap_bu_khong_duoc_trung_gio(): void
    {
        $ticket = $this->work($this->createTicket());
        $row = ['work_kind' => 'fix', 'started_at' => '2026-12-14T08:00', 'ended_at' => '2026-12-14T08:40', 'description' => 'Kiểm tra log', 'manual_reason' => 'Quên bấm giờ'];
        $this->command('wp', $ticket, 'work-logs', $row);
        $this->command('wp', $ticket, 'work-logs', ['started_at' => '2026-12-14T08:30', 'ended_at' => '2026-12-14T08:50'] + $row, 422);
        $old = $ticket->workLogs()->first();
        $this->command('wp', $ticket, 'work-logs', ['ended_at' => '2026-12-14T08:30', 'replaces_id' => $old->id] + $row);
        $this->assertNotNull($old->fresh()->voided_at, 'Phiên cũ được giữ làm vết');
        $this->assertSame(1800, (int) $ticket->workLogs()->whereNull('voided_at')->sum('seconds'));
    }

    public function test_khong_dung_duoc_bo_dem_cua_nguoi_khac(): void
    {
        $ticket = $this->work($this->createTicket());
        $this->command('wp', $ticket, 'timer', ['work_kind' => 'fix']);
        $this->actingAs($this->user('support'))->postJson('/work-logs/'.WorkLog::first()->id.'/stop')->assertNotFound();
    }
}
