<?php

namespace Tests\Feature;

use App\Models\OutboxEntry;
use App\Services\Mail\MailDelivery;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Tests\TicketTestCase;

/** U09, U10, U11, U24 và nguyên tắc chỉ đổi trạng thái khi có bằng chứng gửi. */
class MailTest extends TicketTestCase
{
    public function test_u09_man_soan_thu_khong_lo_noi_dung_noi_bo(): void
    {
        $ticket = $this->ready();
        $this->actingAs($this->user('wp'))->post("/tickets/{$ticket->code}/notes", ['body' => 'Khách này hay đổi ý, đừng báo giá', 'files' => [UploadedFile::fake()->image('noi-bo.png')]], ['Accept' => 'application/json'])->assertOk();
        $page = $this->actingAs($this->user('support'))->get("/tickets/{$ticket->code}/messages/create")->assertOk();
        $page->assertDontSee('hay đổi ý')->assertDontSee('noi-bo.png')->assertDontSee('wp@canhcam.example');

        $file = $ticket->attachments()->first();
        $this->send($ticket, 'result', ['attachment_ids' => [$file->id]], 422);
        $this->send($ticket, 'result', ['cc' => 'wp@canhcam.example'], 422);
        $this->assertSame('READY_TO_REPLY', $ticket->status->value);
    }

    public function test_u10_chi_resolved_khi_thu_duoc_chap_nhan(): void
    {
        $ticket = $this->ready();
        $this->draft($ticket);
        $this->assertSame(['READY_TO_REPLY', null], [$ticket->refresh()->status->value, $ticket->first_response_at]);

        $this->mailFails(new UnexpectedResponseException('550 mailbox unavailable', 550));
        $message = $this->send($ticket);
        $this->assertSame(['failed', 'READY_TO_REPLY'], [$message->state, $ticket->status->value]);
        $this->assertNull($ticket->first_response_at);

        $this->mailFails(null);
        $this->postJson("/tickets/{$ticket->code}/messages/{$message->id}/manage", ['operation' => 'retry'])->assertOk();
        $this->assertSame(['sent', 'RESOLVED'], [$message->fresh()->state, $ticket->fresh()->status->value]);
        $this->assertCount(1, $this->mailbox()->filter(fn ($m) => $m->getEnvelope()->getRecipients()[0]->getAddress() === 'lienhe@example.com'));
    }

    public function test_u11_mat_ket_noi_giua_chung_khong_tu_phat_lai(): void
    {
        $ticket = $this->ready();
        $this->mailFails(new TransportException('Connection to "smtp" has been closed unexpectedly.'));
        $message = $this->send($ticket);
        $this->assertSame(['unknown', 'READY_TO_REPLY'], [$message->state, $ticket->status->value]);

        $this->mailFails(null);
        $entry = OutboxEntry::where('message_id', $message->id)->first();
        $this->assertSame('skipped', app(MailDelivery::class)->deliver($entry->id));
        $this->artisan('ticket:outbox')->assertSuccessful();
        $this->assertSame('unknown', $message->fresh()->state);

        $this->postJson("/tickets/{$ticket->code}/messages/{$message->id}/manage", ['operation' => 'retry'])->assertStatus(422);
        $this->postJson("/tickets/{$ticket->code}/messages/{$message->id}/manage", ['operation' => 'confirm_sent', 'sent_at' => vn_input(now()), 'evidence' => 'Có trong hộp thư đã gửi'])->assertOk();
        $this->assertSame(['sent', 'RESOLVED'], [$message->fresh()->state, $ticket->fresh()->status->value]);
    }

    public function test_u11_tien_trinh_chet_khi_dang_gui_thi_chuyen_chua_ro(): void
    {
        $ticket = $this->ready();
        config(['ticketing.mail.paused' => true]);
        $message = $this->send($ticket);
        $entry = OutboxEntry::where('message_id', $message->id)->first();
        $entry->update(['state' => 'processing', 'locked_at' => now()->subHour()]);
        config(['ticketing.mail.paused' => false]);
        $this->artisan('ticket:outbox')->assertSuccessful();
        $this->assertSame(['unknown', 'unknown'], [$entry->fresh()->state, $message->fresh()->state]);
        $this->assertCount(0, $this->mailbox()->filter(fn ($m) => $m->getEnvelope()->getRecipients()[0]->getAddress() === 'lienhe@example.com'));
    }

    public function test_loi_tam_thoi_duoc_hen_thu_lai(): void
    {
        $ticket = $this->createTicket();
        $this->mailFails(new UnexpectedResponseException('451 try again later', 451));
        $message = $this->send($ticket, 'ack');
        $entry = OutboxEntry::where('message_id', $message->id)->first();
        $this->assertSame(['queued', 'pending'], [$message->state, $entry->state]);
        $this->assertTrue($entry->available_at->isFuture());
        $this->mailFails(null);
        $this->travel(10)->minutes();
        $this->artisan('ticket:outbox')->assertSuccessful();
        $this->assertSame('sent', $message->fresh()->state);
        $this->assertNotNull($ticket->fresh()->first_response_at);
    }

    public function test_thu_tien_do_khong_chuyen_buoc(): void
    {
        $ticket = $this->work($this->createTicket());
        $this->send($ticket, 'progress');
        $this->assertSame('IN_PROGRESS', $ticket->status->value);
        $this->send($ticket, 'result', [], 422);
    }

    public function test_xep_gui_hai_lan_chi_co_mot_thu(): void
    {
        $ticket = $this->ready();
        $draft = $this->draft($ticket);
        $body = ['message_id' => $draft['message_id'], 'draft_stamp' => $draft['draft_stamp'], 'confirmed' => true, '_idem' => 'gui-1'];
        $this->postJson("/tickets/{$ticket->code}/messages/send", $body)->assertOk();
        $this->postJson("/tickets/{$ticket->code}/messages/send", $body)->assertOk();
        $this->postJson("/tickets/{$ticket->code}/messages/send", ['_idem' => 'gui-2'] + $body)->assertStatus(422);
        $this->assertSame(1, OutboxEntry::where('message_id', $draft['message_id'])->count());
    }

    public function test_ban_nhap_doi_sau_khi_xem_truoc_phai_xem_lai(): void
    {
        $ticket = $this->ready();
        $draft = $this->draft($ticket);
        $this->draft($ticket, 'result', ['draft_id' => $draft['message_id'], 'to' => 'nguoikhac@example.com']);
        $this->postJson("/tickets/{$ticket->code}/messages/send", ['message_id' => $draft['message_id'], 'draft_stamp' => $draft['draft_stamp'], 'confirmed' => true, 'accept_warnings' => true])->assertStatus(409);
    }

    public function test_nguoi_nhan_la_va_bien_chua_dien_deu_bi_chan_hoac_canh_bao(): void
    {
        $ticket = $this->ready();
        $draft = $this->draft($ticket, 'result', ['to' => 'la@khac.example', 'body' => 'Kết quả: {{ket_qua}}']);
        $this->assertNotEmpty($draft['warnings']);
        $this->assertStringContainsString('ket_qua', implode(' ', $draft['errors']));
    }

    public function test_ghi_nhan_thu_da_gui_tu_hop_thu_khong_phat_lai(): void
    {
        $ticket = $this->ready();
        $draft = $this->draft($ticket);
        $before = $this->mailbox()->count();
        $this->postJson("/tickets/{$ticket->code}/messages/send", ['message_id' => $draft['message_id'], 'draft_stamp' => $draft['draft_stamp'], 'confirmed' => true, 'external' => true, 'sent_at' => vn_input(now()), 'evidence' => 'Thư trong hộp thư đã gửi'])->assertOk();
        $this->assertSame('RESOLVED', $ticket->fresh()->status->value);
        $this->assertSame($before, $this->mailbox()->count());
    }

    public function test_u24_chan_dong_khi_thieu_can_cu(): void
    {
        $ticket = $this->ready();
        $this->send($ticket);
        $close = ['resolution_summary' => 'Đã sửa rewrite', 'close_reason' => 'customer_confirmed', 'close_evidence' => 'Khách đồng ý lúc 11:10'];
        $this->command('support', $ticket, 'close', ['close_reason' => 'approved_exception'] + $close, 422);

        $reply = $this->inbound([], $ticket, 'supplement');
        $this->command('support', $ticket, 'close', $close, 422)->assertJsonFragment(['details' => ['Không còn thư khách chưa xử lý']]);
        $this->command('support', $ticket, 'handle-message', ['message_id' => $reply->id, 'outcome' => 'Khách chỉ hỏi thêm']);
        $this->command('support', $ticket, 'close', $close);
        $this->assertSame('CLOSED', $ticket->status->value);
    }

    public function test_u24_thu_ket_qua_bi_tra_lai_dua_ve_cho_phan_hoi(): void
    {
        $ticket = $this->ready();
        $message = $this->send($ticket);
        $this->assertSame('RESOLVED', $ticket->status->value);
        $bounce = $this->inbound(['from_email' => 'mailer-daemon@example.com', 'subject' => 'Undelivered Mail Returned to Sender']);
        $this->postJson("/inbox/messages/{$bounce->id}/bounce", ['sent_message_id' => $message->id])->assertOk();
        $ticket->refresh();
        $this->assertSame(['READY_TO_REPLY', true, 'bounced'], [$ticket->status->value, $ticket->delivery_failed, $message->fresh()->state]);
        $this->send($ticket);
        $this->assertSame(['RESOLVED', false], [$ticket->status->value, $ticket->delivery_failed]);
    }

    public function test_dong_ngoai_le_can_phieu_duyet_noi_bo(): void
    {
        $ticket = $this->ready();
        $this->send($ticket);
        $this->command('support', $ticket, 'approvals', ['kind' => 'closing', 'title' => 'Đóng do khách im lặng', 'scope' => 'Đã nhắc hai lần']);
        $id = $ticket->approvals()->first()->id;
        $this->command('support', $ticket, 'decide-approval', ['approval_id' => $id, 'decision' => 'approved', 'decided_by_party' => 'internal', 'evidence' => 'x'], 422);
        $this->command('pm', $ticket, 'decide-approval', ['approval_id' => $id, 'decision' => 'approved', 'decided_by_party' => 'internal', 'evidence' => 'Đã xem hai thư nhắc']);
        $this->command('support', $ticket, 'close', ['resolution_summary' => 'Đã sửa', 'close_reason' => 'approved_exception', 'close_evidence' => 'Phiếu duyệt']);
        $this->assertSame('CLOSED', $ticket->status->value);
    }

    public function test_moi_truong_thu_khong_gui_ra_dia_chi_la(): void
    {
        $this->mailFails(new TransportException('không được gọi tới'));
        config(['ticketing.mail.allowed_recipients' => []]);
        $message = $this->send($this->createTicket(), 'ack');
        $this->assertSame('failed', $message->state);
        $this->assertStringContainsString('Môi trường thử', $message->last_error);
    }
}
