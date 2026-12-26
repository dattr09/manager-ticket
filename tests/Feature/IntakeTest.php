<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\Ticket;
use Illuminate\Http\UploadedFile;
use Tests\TicketTestCase;

/** U01, U02, U03 và nhập việc tồn. */
class IntakeTest extends TicketTestCase
{
    public function test_u01_luu_du_truong_tieng_viet_lien_ket_nhan_va_tep(): void
    {
        $response = $this->actingAs($this->user('support'))->post('/tickets', $this->newTicketInput([
            'subject' => 'Đổi tên miền, trang con lỗi 404', 'tags' => '404, WPML', 'received_at' => '2026-12-14T08:35',
            'links' => [['label' => 'Trang lỗi', 'url' => 'https://shop.example.com/san-pham'], ['label' => 'Trang đúng', 'url' => 'https://shop.example.com']],
            'files' => [UploadedFile::fake()->image('ảnh lỗi.png', 20, 20)],
        ]), ['Accept' => 'application/json'])->assertCreated();
        $ticket = Ticket::with('links', 'tags', 'attachments')->where('code', $response->json('ticket_code'))->first();
        $this->assertMatchesRegularExpression('/^CC-202612-\d{6}$/', $ticket->code);
        $this->assertSame('Đổi tên miền, trang con lỗi 404', $ticket->subject);
        $this->assertSame('08:35 14/12/2026', vn($ticket->received_at));
        $this->assertSame([2, 2, 1], [$ticket->links->count(), $ticket->tags->count(), $ticket->attachments->count()]);
        $this->assertSame('ảnh lỗi.png', $ticket->attachments[0]->original_name);
        $this->assertSame('shop.example.com', $ticket->website->domain);
        $this->get("/tickets/{$ticket->code}")->assertOk()->assertSee('Đổi tên miền, trang con lỗi 404')->assertSee('ảnh lỗi.png');
    }

    public function test_u02_chua_ro_website_thi_vao_hang_xac_minh(): void
    {
        $message = $this->inbound(['website_id' => null]);
        $this->assertSame('needs_review', $message->state);
        $this->assertNull($message->customer_id);
        $this->assertSame($this->user('support')->id, $message->holder_id);
        $this->assertNotNull($message->remind_at);
        $this->actingAs($this->user('support'))->patchJson("/inbox/messages/{$message->id}", ['state' => 'unprocessed', 'holder_id' => $message->holder_id, 'remind_at' => vn_input(now()->addHour())])->assertStatus(422);
    }

    public function test_u03_nhan_nut_tao_hai_lan_chi_co_mot_ticket(): void
    {
        $input = $this->newTicketInput(['_idem' => 'nut-tao-1']);
        $before = Ticket::count();
        $first = $this->actingAs($this->user('support'))->postJson('/tickets', $input)->assertCreated()->json('ticket_code');
        $this->assertSame($first, $this->postJson('/tickets', $input)->assertSuccessful()->json('ticket_code'));
        $this->assertSame($before + 1, Ticket::count());
        $this->postJson('/tickets', ['subject' => 'Nội dung khác'] + $input)->assertStatus(409);
    }

    public function test_u03_nhap_lai_cung_thu_thi_bao_trung(): void
    {
        $data = ['message_id' => '<abc@mail.example>', 'body' => 'Trang con báo lỗi'];
        $first = $this->inbound($data);
        $this->assertSame($first->id, $this->inbound($data)->id);
        $copy = $this->inbound(['body' => 'Trang con  báo lỗi', 'subject' => 'Fwd: Trang con 404']);
        $this->assertSame([$first->id, 'needs_review'], [$copy->duplicate_of_id, $copy->state]);
        $this->assertSame(2, Message::where('direction', 'in')->count());
    }

    public function test_tao_ticket_tu_thu_gan_dung_thu_goc(): void
    {
        $message = $this->inbound();
        $ticket = $this->createTicket(['message_id' => $message->id]);
        $this->assertSame('linked', $message->fresh()->state);
        $this->assertSame('original', $ticket->messages()->first()->pivot->purpose);
        $this->assertTrue($ticket->unhandledMessages()->doesntExist());
    }

    public function test_website_khong_thuoc_khach_thi_tu_choi(): void
    {
        $this->actingAs($this->user('support'))->postJson('/tickets', $this->newTicketInput(['customer_id' => $this->site('corp.example.com')->customer_id]))->assertStatus(422);
    }

    public function test_viec_ton_giu_ma_cu_va_khong_tao_sla(): void
    {
        $ticket = $this->createTicket(['source' => 'legacy', 'legacy_ref' => 'Bảng 2026 dòng 41', 'received_at' => '2026-11-02T09:00']);
        $this->assertSame(0, $ticket->slaTargets()->count());
        $this->postJson('/tickets', $this->newTicketInput(['source' => 'legacy', 'legacy_ref' => 'Bảng 2026 dòng 41']))->assertStatus(422);
    }

    public function test_che_bi_mat_khach_dan_vao_mo_ta(): void
    {
        $ticket = $this->createTicket(['description' => "Tài khoản admin\nMật khẩu: Hoa#2026xyz\nMong hỗ trợ"]);
        $this->assertStringNotContainsString('Hoa#2026xyz', $ticket->description);
        $this->assertDatabaseMissing('idempotency_keys', ['response' => 'Hoa#2026xyz']);
    }

    public function test_thu_html_chi_giu_van_ban(): void
    {
        $message = $this->inbound(['body' => '<p>Xin chào</p><script>alert(1)</script><img src="https://x.example/a.gif">']);
        $this->assertSame('Xin chào', $message->body);
    }
}
