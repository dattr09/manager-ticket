<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Customer;
use App\Models\DevGroup;
use App\Models\Setting;
use App\Models\Ticket;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\SupportTestCase;

class TicketTest extends SupportTestCase
{
    public function test_every_support_page_opens(): void
    {
        $customer = $this->customer();
        $ticket = $customer->tickets()->first();
        $pages = ['/', '/?status=all&q=form', '/?status=late', '/tickets/create', "/tickets/{$ticket->id}", '/report', '/replies', '/customers', '/customers/create', "/customers/{$customer->id}", "/customers/{$customer->id}?all=1",
            "/customers/{$customer->id}/edit", "/customers/{$customer->id}/accounts", '/renewals', '/renewals?kind=ssl', '/renewals/create', '/renewals/'.$customer->renewals()->first()->id, '/account'];
        foreach ($pages as $page) {
            $this->support()->get($page)->assertOk();
        }
        foreach (['/settings', '/settings/users/create'] as $page) {
            $this->support()->get($page)->assertForbidden();
            $this->support('admin')->get($page)->assertOk();
        }
    }

    public function test_guests_are_sent_to_login(): void
    {
        foreach (['/', '/customers', '/report', '/renewals', '/files/1'] as $page) {
            $this->get($page)->assertRedirect('/login');
        }
    }

    public function test_new_customer_is_created_and_items_are_numbered(): void
    {
        $this->support()->post('/tickets', $this->ticketInput())->assertRedirect();
        $customer = $this->customer('Khách Mới');
        $this->support()->post('/tickets', $this->ticketInput(['customer' => ' khách mới ', 'items' => [['content' => 'Ý hai', 'deadline' => '2027-01-05', 'effort' => '2h'], ['content' => 'Ý ba', 'assignee' => 'Support demo']]]))
            ->assertRedirect(route('customers.show', $customer))->assertSessionHas('success', 'Đã lưu ý 2, 3 của Khách Mới.');
        $this->assertSame([1, 2, 3], $customer->tickets()->orderBy('number')->pluck('number')->all());
        $this->get(route('tickets.create', ['customer' => $customer->id]))->assertSee('value="Khách Mới"', false);
        // Tên khác dấu là khách khác.
        $this->support()->post('/tickets', $this->ticketInput(['customer' => 'Khach Moi']));
        $this->assertSame(2, Customer::whereIn('name', ['Khách Mới'])->count());
    }

    public function test_one_bad_item_saves_nothing_and_names_the_line(): void
    {
        $before = Ticket::count();
        $this->support()->post('/tickets', $this->ticketInput(['items' => [['content' => 'Đúng'], ['content' => '', 'error_url' => 'javascript:alert(1)']]]))
            ->assertSessionHasErrors(['items.1.content' => 'Hãy nhập nội dung yêu cầu ở dòng 2.', 'items.1.error_url']);
        $this->support()->post('/tickets', $this->ticketInput(['items' => []]))->assertSessionHasErrors('items');
        $this->assertSame([$before, 0], [Ticket::count(), Customer::where('name', 'Khách Mới')->count()]);
    }

    public function test_menu_state_is_remembered(): void
    {
        $this->support()->get('/')->assertSee('class="shell"', false)->assertSee('/assets/bootstrap.min.css?v=', false);
        $this->support()->withUnencryptedCookie('menu', 'mini')->get('/')->assertSee('class="shell mini"', false);
    }

    public function test_status_change_keeps_history_and_dates(): void
    {
        $ticket = $this->customer()->tickets()->where('number', 2)->first();
        $this->support()->post("/tickets/{$ticket->id}/status", ['status' => 'done'])->assertRedirect();
        $ticket->refresh();
        $this->assertSame('done', $ticket->status);
        $this->assertNotNull($ticket->done_at);
        $this->assertSame('Trạng thái: Mới → Đã phản hồi khách', $ticket->logs()->latest('id')->first()->body);
        $this->support()->post("/tickets/{$ticket->id}/status", ['status' => 'doing']);
        $this->assertNull($ticket->refresh()->done_at);
        $this->support()->post("/tickets/{$ticket->id}/status", ['status' => 'sai'])->assertSessionHasErrors('status');
    }

    public function test_editing_a_stale_page_is_refused(): void
    {
        $ticket = $this->customer()->tickets()->first();
        $old = $this->editInput($ticket);
        $this->at('2026-12-28 09:05');
        $this->support()->patch("/tickets/{$ticket->id}", ['content' => 'Bản mới', 'assignee' => 'Dũng'] + $old)->assertSessionHasNoErrors();
        $this->assertSame('Bản mới', $ticket->refresh()->content);
        $this->assertStringContainsString('Người làm: An → Dũng', $ticket->logs()->latest('id')->first()->body);
        $this->support()->patchJson("/tickets/{$ticket->id}", ['content' => 'Ghi đè'] + $old)->assertStatus(409);
        $this->assertSame('Bản mới', $ticket->refresh()->content);
    }

    public function test_forms_take_no_files_but_old_ones_still_open_and_delete(): void
    {
        $this->support()->get('/tickets/create')->assertOk()->assertDontSee('type="file"', false)->assertDontSee('error_url');
        $this->post('/tickets', $this->ticketInput(['files' => [UploadedFile::fake()->image('moi.png')]]))->assertSessionHasNoErrors();
        $this->assertSame(0, Attachment::count());

        $ticket = $this->customer()->tickets()->firstOrFail();
        $this->get("/tickets/{$ticket->id}")->assertOk()->assertDontSee('type="file"', false)->assertDontSee('đã lưu trước đây')->assertDontSee('error_url');
        $ticket->update(['error_url' => 'https://loi.example.com']);
        $this->attach($ticket, UploadedFile::fake()->image('loi.png', 40, 40));
        $file = Attachment::firstOrFail();
        $this->get("/tickets/{$ticket->id}")->assertSee('loi.png')->assertSee('https://loi.example.com');
        $this->get("/customers/{$ticket->customer_id}")->assertSee('loi.png');
        $this->get("/files/{$file->id}")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->delete("/files/{$file->id}")->assertRedirect();
        Storage::disk('local')->assertMissing('attachments/'.$file->storage_key);
    }

    public function test_list_shows_one_row_per_customer(): void
    {
        $page = $this->support()->get('/')->assertOk();
        $this->assertSame(3, $page->viewData('rows')->total());
        $school = $this->customer();
        $page->assertSee("/customers/{$school->id}#y1", false)->assertSee("/customers/{$school->id}#y4", false)->assertSee('2 ý');
        // Lọc thì chỉ hiện các ý khớp.
        $page = $this->get('/?assignee=Châu')->assertOk();
        $this->assertSame([2], $page->viewData('tickets')->flatten()->pluck('number')->all());
        $this->get('/?status=done')->assertOk()->assertSee("/customers/{$school->id}?all=1#y3", false);
        // Trang khách có đủ nội dung từng ý.
        $this->get("/customers/{$school->id}")->assertOk()->assertSeeInOrder(['id="y1"', 'id="y2"', 'id="y4"'], false)->assertDontSee('id="y3"', false)->assertSee('cần thêm khóa kết nối');
    }

    public function test_customer_text_is_escaped_and_links_open_safely(): void
    {
        $html = (string) linkify('<script>x</script> https://a.example/?b=1&c="><img>');
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img>', $html);
        $this->assertStringContainsString('<a href="https://a.example/?b=1&amp;c=" target="_blank" rel="noopener noreferrer">', $html);
    }

    public function test_secrets_are_encrypted_at_rest(): void
    {
        $customer = $this->customer();
        $this->support()->post("/customers/{$customer->id}/accounts", ['accounts' => 'mat khau: gia-lap-1'])->assertRedirect();
        $ticket = $customer->tickets()->first();
        $ticket->update(['support_note' => 'ghi chu gia-lap-2']);
        $this->assertStringNotContainsString('gia-lap', DB::table('customers')->find($customer->id)->accounts.DB::table('tickets')->find($ticket->id)->support_note);
        $this->support()->get("/customers/{$customer->id}")->assertDontSee('gia-lap-1');
        $this->support()->get("/customers/{$customer->id}/accounts")->assertSee('gia-lap-1');
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'accounts_viewed')->count());
        $this->assertStringNotContainsString('gia-lap', DB::table('audit_logs')->pluck('data')->join(' '));
    }

    public function test_report_text_matches_the_chat_format(): void
    {
        Setting::put('report_greeting', 'Chào, đến ngày {ngày}.');
        $url = fn (string $name) => $this->customer($name)->shareUrl();
        $text = $this->support()->get('/report')->assertOk()->viewData('text');
        $this->assertSame(implode("\n", [
            'Chào, đến ngày 28/12/2026.', '',
            'A. Nâng Cấp Triển Khai:', "1/Logistics Mẫu - {$url('Logistics Mẫu')} - Dũng - 04/01 - ý 1 (Đợi cấu hình HTTPS)", '',
            'D. Wordpress - Laravel:', "1/Trường học Mẫu - {$url('Trường học Mẫu')} - An - 31/12 - ý 1,2", '',
            'E. FE .NET:', "1/Khách sạn Mẫu - {$url('Khách sạn Mẫu')} - Châu - 30/12 - ý 2 (ưu tiên)", '',
            'F. BE .NET:', "1/Khách sạn Mẫu - {$url('Khách sạn Mẫu')} - Bình - 27/12 - ý 1", '',
            'Chưa chọn mảng:', "1/Logistics Mẫu - {$url('Logistics Mẫu')} - ý 2",
        ]), $text);
        $this->assertSame(4, DevGroup::count());
    }

    public function test_report_follows_selection_and_marks_only_new_ones_as_sent(): void
    {
        $school = $this->customer()->tickets()->orderBy('number')->get();
        $text = $this->support()->postJson('/report/text', ['ids' => [$school[1]->id]])->assertOk()->json('text');
        $this->assertStringContainsString('ý 2', $text);
        $this->assertStringNotContainsString('Khách sạn', $text);
        $this->support()->post('/report/sent', ['ids' => $school->pluck('id')->all()])->assertRedirect('/report');
        $this->assertSame(['doing', 'sent', 'done', 'dev_done'], $this->customer()->tickets()->orderBy('number')->pluck('status')->all());
    }
}
