<?php

namespace Tests\Feature;

use App\Actions\Tickets\CloseChecklist;
use Tests\TicketTestCase;

/** Ca A, B, C ở mục 16.1 và U14–U17. */
class WorkflowTest extends TicketTestCase
{
    private const CLOSE = ['resolution_summary' => 'Đã xử lý và kiểm tra', 'close_reason' => 'customer_confirmed', 'close_evidence' => 'Khách trả lời đồng ý'];

    public function test_ca_a_di_doi_hosting_trang_con_404(): void
    {
        $this->at('2026-12-14 09:05');
        $ticket = $this->createTicket(['received_at' => '2026-12-14T09:00']);
        $this->at('2026-12-14 09:10');
        $this->send($ticket, 'ack');
        $this->work($ticket);
        $this->command('wp', $ticket, 'timer', ['work_kind' => 'analysis']);
        $this->at('2026-12-14 09:25');
        $this->command('wp', $ticket, 'request-transfer', ['reason' => 'Trang con lỗi, thiếu quyền kiểm tra host']);
        $this->assign($ticket, 'INFRA', 'infra', ['handover' => 'Trang chủ chạy, /san-pham 404. Đã thử lưu lại permalink.']);
        $this->assertSame(900, (int) $ticket->workLogs()->sum('seconds'), 'Bộ đếm người cũ dừng và giữ công');
        $this->at('2026-12-14 09:35');
        $this->command('infra', $ticket, 'accept');
        $this->command('infra', $ticket, 'start');
        $this->at('2026-12-14 10:05');
        $this->command('infra', $ticket, 'changes', ['environment' => 'production', 'risk' => 'normal', 'summary' => 'Sửa rewrite', 'approver' => 'Trưởng nhóm', 'deployed_at' => vn_input(now()), 'item_ids' => $ticket->items->pluck('id')->all()]);
        $this->submit($ticket, 'infra');
        $item = $ticket->items[0]->id;
        $this->at('2026-12-14 10:15');
        $this->recordRun($ticket, $item, 'fail');
        $this->command('tester', $ticket, 'pass-test', [], 422);
        $this->command('tester', $ticket, 'fail-test', ['reason' => 'URL sai chuyển về trang chủ', 'reproduce' => 'Mở /khong-ton-tai']);
        $this->send($ticket, 'result', [], 422);
        $this->at('2026-12-14 10:25');
        $this->send($ticket, 'progress');
        $this->assertSame('IN_PROGRESS', $ticket->status->value);
        $this->submit($ticket, 'infra');
        $this->at('2026-12-14 10:45');
        $this->recordRun($ticket, $item);
        $this->command('tester', $ticket, 'pass-test');
        $this->send($ticket);
        $this->assertSame('RESOLVED', $ticket->status->value);
        $this->at('2026-12-14 11:10');
        $this->inbound(['subject' => 'Re: đã ổn'], $ticket, 'confirmation');
        $this->command('support', $ticket, 'close', self::CLOSE);

        $this->assertSame('CLOSED', $ticket->status->value);
        $this->assertSame(600, (int) $ticket->received_at->diffInSeconds($ticket->first_response_at));
        $this->assertSame(2, $ticket->assignments()->count());
        $this->assertSame(['fail', 'pass'], $ticket->items[0]->testRuns()->orderBy('id')->pluck('result')->all());
        $this->actingAs($this->user('support'))->get("/tickets/{$ticket->code}")->assertOk();
    }

    public function test_ca_b_ba_hang_muc_banner_tach_rieng(): void
    {
        $ticket = $this->createTicket(['domain' => 'corp.example.com', 'category' => 'N01', 'items' => [
            ['title' => 'Form tiếng Đức', 'source_no' => '1'], ['title' => 'Redirect URL cũ', 'source_no' => '2'], ['title' => 'Banner mới', 'source_no' => '3'],
        ]]);
        [$form, $redirect, $banner] = $ticket->items->all();
        $this->work($ticket, 'DOTNET_FE', 'fe');
        $this->command('support', $ticket, 'approvals', ['kind' => 'cost', 'item_id' => $banner->id, 'title' => 'Banner', 'scope' => '1 mẫu', 'amount' => 2000000, 'currency' => 'VND']);
        $this->submit($ticket, 'fe', [$form->id, $redirect->id, $banner->id], 422);
        $this->submit($ticket, 'fe', [$form->id, $redirect->id]);
        $this->recordRun($ticket, $form->id);
        $this->recordRun($ticket, $redirect->id);
        // U14: đạt hai trên ba thì chưa thể xác nhận toàn bộ.
        $this->command('tester', $ticket, 'pass-test', [], 422)->assertJsonPath('details.0', 'Mục 3: chưa có kết quả kiểm cho bản hiện tại');
        $this->send($ticket, 'progress', ['to' => 'lienhe@example.com']);
        $this->assertSame('TESTING', $ticket->status->value);

        $new = $this->createTicket(['domain' => 'corp.example.com', 'category' => 'N01', 'subject' => 'Banner mới', 'related_code' => $ticket->code]);
        $this->command('support', $ticket, 'withdraw-item', ['item_id' => $banner->id, 'approver_name' => 'Anh Minh', 'evidence' => "Khách đồng ý tách sang {$new->code}"]);
        $this->command('tester', $ticket, 'pass-test');
        $this->send($ticket);
        $this->command('support', $ticket, 'close', self::CLOSE);
        $this->assertSame('CLOSED', $ticket->status->value);
        $this->assertSame(['1', '2', '3'], $ticket->items()->orderBy('position')->pluck('source_no')->all());

        $csv = $this->post('/reports/exports', ['format' => 'client', 'previewed' => 1, 'customer' => (string) $ticket->customer_id, 'from' => '2026-12-01', 'to' => '2026-12-31'])->assertOk()->streamedContent();
        $line = collect(explode("\n", $csv))->first(fn ($l) => str_contains($l, $ticket->code) && str_contains($l, 'Banner mới'));
        $this->assertStringContainsString('Không triển khai đợt này', $line);
    }

    public function test_ca_c_cho_doi_tac_dong_roi_mo_vong_hai(): void
    {
        $ticket = $this->work($this->createTicket(['subject' => 'Đơn vẫn On hold sau thanh toán']));
        $this->command('wp', $ticket, 'wait', ['reason' => 'VENDOR', 'waiting_for' => 'Cổng thanh toán', 'request' => 'Đối chiếu giao dịch', 'external_ref' => 'PAY-881', 'remind_at' => vn_input(now()->addHours(3))]);
        $this->travel(1)->hours();
        $this->command('wp', $ticket, 'resume', ['evidence' => 'Đối tác xác nhận webhook lỗi', 'next_action' => 'Kiểm lại', 'next_action_at' => vn_input(now()->addHour())]);
        $this->submit($ticket);
        $item = $ticket->items[0];
        $this->recordRun($ticket, $item->id);
        $this->command('tester', $ticket, 'pass-test');
        $first = $this->send($ticket);
        $this->command('support', $ticket, 'close', self::CLOSE);

        // U17: khách báo lại cùng lỗi.
        $this->travel(1)->days();
        $this->command('support', $ticket, 'reopen', ['reason' => 'Cùng đơn lại On hold', 'item_ids' => [$item->id], 'keep_assignee' => true, 'next_action_at' => vn_input(now()->addHour())]);
        $this->assertSame([2, 'ASSIGNED', null], [$ticket->cycle_no, $ticket->status->value, $ticket->closed_at]);
        $this->assertNotNull($ticket->cycles()->where('cycle_no', 1)->first()->closed_at);
        $this->assertSame(2, $ticket->slaTargets()->where('type', 'resolution')->count());
        $this->assertSame(1, $ticket->slaTargets()->where('type', 'first_response')->count());
        $this->assertSame('sent', $first->fresh()->state);
        $this->command('wp', $ticket, 'accept');
        $this->command('wp', $ticket, 'start');
        $this->submit($ticket);
        $this->command('tester', $ticket, 'pass-test', [], 422); // Bằng chứng vòng 1 không dùng lại.
        $this->recordRun($ticket, $item->id);
        $this->command('tester', $ticket, 'pass-test');
        $this->send($ticket);
        $this->command('support', $ticket, 'close', self::CLOSE);
        $this->assertSame('CLOSED', $ticket->status->value);
        $this->assertSame(2, $ticket->cycles()->whereNotNull('closed_at')->count());
    }

    public function test_u15_ban_trien_khai_moi_lam_het_hieu_luc_ket_qua_cu(): void
    {
        $ticket = $this->ready();
        $this->send($ticket);
        $this->command('support', $ticket, 'changes', ['environment' => 'production', 'risk' => 'normal', 'summary' => 'Đổi plugin', 'approver' => 'PM', 'deployed_at' => vn_input(now()), 'item_ids' => $ticket->items->pluck('id')->all()]);
        $this->command('support', $ticket, 'close', self::CLOSE, 422);
        $other = $this->ready();
        $this->command('support', $other, 'rework', ['reason' => 'Đổi plugin', 'item_ids' => $other->items->pluck('id')->all()]);
        $this->assertSame(1, $other->items[0]->testRuns()->count());
        $this->assertNotEmpty(CloseChecklist::unverifiedItems($other));
        $this->submit($other);
        $this->command('tester', $other, 'pass-test', [], 422);
    }

    public function test_u15_dat_tren_staging_chua_du_cho_production(): void
    {
        $ticket = $this->work($this->createTicket());
        $this->submit($ticket);
        $this->recordRun($ticket, $ticket->items[0]->id, 'pass', 'staging');
        $this->command('tester', $ticket, 'pass-test', [], 422);
    }

    public function test_u16_bao_gia_ban_hai_can_duyet_lai(): void
    {
        $ticket = $this->work($this->createTicket());
        $item = $ticket->items[0]->id;
        $quote = ['kind' => 'cost', 'item_id' => $item, 'title' => 'Banner', 'scope' => '1 mẫu', 'amount' => 1000000, 'currency' => 'VND'];
        $this->command('support', $ticket, 'approvals', $quote);
        $v1 = $ticket->approvals()->first();
        $this->command('support', $ticket, 'decide-approval', ['approval_id' => $v1->id, 'decision' => 'approved', 'decided_by_party' => 'customer', 'approver_name' => 'Anh Minh', 'evidence' => 'Thư 09:00']);
        $this->command('support', $ticket, 'approvals', ['root_id' => $v1->id, 'scope' => '3 mẫu', 'amount' => 3000000] + $quote);
        $this->assertSame('superseded', $v1->fresh()->decision);
        $this->submit($ticket, 'wp', null, 422);
        $v2 = $ticket->approvals()->where('version', 2)->first();
        $this->command('support', $ticket, 'decide-approval', ['approval_id' => $v2->id, 'decision' => 'approved', 'decided_by_party' => 'customer', 'approver_name' => 'Anh Minh', 'evidence' => 'Thư 10:00']);
        $this->submit($ticket);
        $this->assertSame('TESTING', $ticket->status->value);
    }

    public function test_thay_doi_rui_ro_cao_can_sao_luu_va_nguoi_kiem_khac(): void
    {
        $this->user('infra')->syncRoles(['handler', 'tester']);
        $ticket = $this->work($this->createTicket(), 'INFRA', 'infra');
        $change = ['environment' => 'production', 'risk' => 'high', 'summary' => 'Đổi DNS', 'approver' => 'PM', 'deployed_at' => vn_input(now()), 'item_ids' => $ticket->items->pluck('id')->all()];
        $this->command('infra', $ticket, 'changes', $change, 422);
        $this->command('infra', $ticket, 'changes', $change + ['backup_ref' => 'bk-1214', 'rollback_plan' => 'Trả bản ghi cũ', 'stop_criteria' => 'Mất mail quá 5 phút']);
        $ticket->items->flatMap->checklist->each(fn ($s) => $this->command('infra', $ticket, 'checklist', ['operation' => 'done', 'checklist_id' => $s->id]));
        $this->command('infra', $ticket, 'submit-test', ['changes' => 'x', 'how_to_test' => 'x', 'environment' => 'production', 'reviewer_id' => $this->user('infra')->id, 'item_ids' => $ticket->items->pluck('id')->all()], 422);
    }

    public function test_ghi_trung_tro_ve_ma_chinh_cung_khach(): void
    {
        $main = $this->createTicket();
        $other = $this->createTicket(['domain' => 'corp.example.com']);
        $copy = $this->createTicket();
        $this->command('support', $copy, 'cancel', ['cancel_reason' => 'duplicate', 'duplicate_code' => $other->code, 'evidence' => 'x'], 422);
        $this->command('support', $copy, 'cancel', ['cancel_reason' => 'duplicate', 'duplicate_code' => $main->code, 'evidence' => 'Cùng thư']);
        $this->assertSame('CANCELLED', $copy->status->value);
        $this->assertSame($main->id, $copy->relationsOut()->first()->target_ticket_id);
        $this->assertSame(0, $copy->slaTargets()->whereIn('state', ['running', 'paused'])->count());
    }
}
