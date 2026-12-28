<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Services\DevAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\SupportTestCase;

class DevLinkTest extends SupportTestCase
{
    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        app(DevAccess::class)->change('123456');
        $this->url = '/'.$this->customer()->share_token;
    }

    public function test_code_is_needed_before_anything_is_shown(): void
    {
        $this->get($this->url)->assertOk()->assertSee('Mã 6 số')->assertDontSee('Trường học Mẫu')->assertHeader('X-Robots-Tag');
        $this->post("{$this->url}/tai-khoan")->assertForbidden();
        $this->post($this->url, ['access_code' => '000000'])->assertSessionHasErrors('access_code');
        $this->get($this->url)->assertDontSee('Trường học Mẫu');
        $this->get('/2222abcd')->assertNotFound();
    }

    public function test_one_code_opens_every_link_until_it_is_changed(): void
    {
        $this->post($this->url, ['access_code' => '123 456'])->assertRedirect($this->url);
        $this->get($this->url)->assertSee('Trường học Mẫu')->assertSee('id="y1"', false)->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/'.$this->customer('Khách sạn Mẫu')->share_token)->assertSee('Khách sạn Mẫu');
        app(DevAccess::class)->change('654321');
        $this->get($this->url)->assertSee('Mã 6 số')->assertDontSee('Trường học Mẫu');
        $this->post($this->url, ['access_code' => '123456'])->assertSessionHasErrors('access_code');
    }

    public function test_accounts_are_sent_only_on_request_and_logged(): void
    {
        $this->post($this->url, ['access_code' => '123456']);
        $this->get($this->url)->assertDontSee('day-la-du-lieu-gia');
        $this->assertStringContainsString('day-la-du-lieu-gia', $this->post("{$this->url}/tai-khoan")->assertOk()->json('accounts'));
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'accounts_viewed_by_link')->count());
    }

    public function test_accounts_are_closed_once_dev_has_nothing_left_to_do(): void
    {
        $this->post($this->url, ['access_code' => '123456']);
        $this->get($this->url)->assertSee('Hiện tài khoản');
        $this->customer()->tickets()->whereIn('status', config('ticketing.report_statuses'))->update(['status' => 'dev_done']);
        $this->get($this->url)->assertOk()->assertDontSee('Hiện tài khoản');
        $this->post("{$this->url}/tai-khoan")->assertForbidden();
        // Support trả lại thì xem lại được.
        $this->customer()->tickets()->where('number', 1)->update(['status' => 'doing']);
        $this->post("{$this->url}/tai-khoan")->assertOk();
    }

    public function test_code_must_be_entered_again_after_eight_hours_even_in_use(): void
    {
        $this->post($this->url, ['access_code' => '123456']);
        $this->at('2026-12-28 16:59');
        $this->get($this->url)->assertSee('Trường học Mẫu');
        $this->at('2026-12-28 17:01');
        $this->get($this->url)->assertSee('Mã 6 số')->assertDontSee('Trường học Mẫu');
        $this->post("{$this->url}/tai-khoan")->assertForbidden();
    }

    public function test_wrong_codes_are_limited_per_browser_then_per_address(): void
    {
        $browser = fn (string $id) => $this->withCookie(config('session.cookie'), str_pad($id, 40, 'x'));
        for ($i = 0; $i < 5; $i++) {
            $browser('a')->post($this->url, ['access_code' => '000000']);
        }
        $this->assertBlocked($browser('a')->post($this->url, ['access_code' => '123456']));
        // Dev khác cùng mạng văn phòng vẫn vào được.
        $browser('b')->post($this->url, ['access_code' => '123456'])->assertSessionHasNoErrors();
        // Đổi trình duyệt liên tục vẫn bị chặn theo địa chỉ.
        for ($i = 0; $i < 30; $i++) {
            $browser("c$i")->post($this->url, ['access_code' => '000000']);
        }
        $this->assertBlocked($browser('d')->post($this->url, ['access_code' => '123456']));
    }

    private function assertBlocked(TestResponse $response): void
    {
        $response->assertSessionHasErrors('access_code');
        $this->assertStringContainsString('quá nhiều lần', session('errors')->first('access_code'));
    }

    public function test_dev_marks_done_and_support_replies(): void
    {
        $ticket = $this->customer()->tickets()->where('number', 1)->first();
        $this->post("{$this->url}/y/1/done", ['dev_name' => 'An'])->assertRedirect($this->url);
        $this->assertSame('doing', $ticket->refresh()->status, 'Chưa nhập mã thì không bấm được.');

        $this->post($this->url, ['access_code' => '123456']);
        $this->post("{$this->url}/y/1/done", ['dev_name' => ''])->assertSessionHasErrors('dev_name');
        $this->post("{$this->url}/y/1/done", ['dev_name' => 'An', 'done_note' => 'Đã nối CRM'])->assertRedirect($this->url);
        $ticket->refresh();
        $this->assertSame(['dev_done', 'An'], [$ticket->status, $ticket->dev_done_by]);
        $this->assertStringEndsWith('28/12 Đã nối CRM', $ticket->dev_note);
        $this->assertSame('An bấm Done: Đã nối CRM', $ticket->logs()->latest('id')->first()->body);
        // Ý đã xong nằm dưới ý còn phải làm.
        $this->get($this->url)->assertSee('An báo xong')->assertSeeInOrder(['id="y2"', 'Đã báo xong (2)', 'id="y1"', 'id="y4"'], false);

        $this->support()->get('/replies')->assertOk()->assertSee('Trường học Mẫu')->assertSee('An báo xong');
        $this->support()->post('/replies', ['ids' => [$ticket->id], 'to' => 'doing', 'reason' => 'Form còn lỗi']);
        $ticket->refresh();
        $this->assertSame(['doing', null, null], [$ticket->status, $ticket->dev_done_at, $ticket->dev_done_by]);
        $this->assertStringContainsString('Trả lại: Form còn lỗi', $ticket->support_note);

        $this->post("{$this->url}/y/1/done", ['dev_name' => 'An']);
        $this->support()->post('/replies', ['ids' => [$ticket->id], 'to' => 'done'])->assertRedirect('/replies');
        $this->assertSame('done', $ticket->refresh()->status);
        $this->assertNotNull($ticket->done_at);
        // Support đã phản hồi khách thì dev không mở lại được nữa.
        $this->post("{$this->url}/y/1/undo")->assertSessionHas('warning');
        $this->assertSame('done', $ticket->refresh()->status);
    }

    public function test_dev_can_undo_a_mistaken_done(): void
    {
        $this->post($this->url, ['access_code' => '123456']);
        $this->post("{$this->url}/y/2/done", ['dev_name' => 'An']);
        $this->post("{$this->url}/y/2/undo")->assertSessionHas('success');
        $this->assertSame('doing', $this->customer()->tickets()->where('number', 2)->value('status'));
        $this->post("{$this->url}/y/99/done", ['dev_name' => 'An'])->assertNotFound();
    }

    public function test_replaced_link_and_inactive_customer_stop_working(): void
    {
        $this->post($this->url, ['access_code' => '123456']);
        $customer = $this->customer();
        $customer->update(['is_active' => false]);
        $this->get($this->url)->assertNotFound();
        $customer->update(['is_active' => true]);
        $this->support()->post("/customers/{$customer->id}/share")->assertRedirect();
        $this->get($this->url)->assertNotFound();
    }

    public function test_files_need_the_code_and_belong_to_the_link(): void
    {
        $this->support()->post('/tickets', $this->ticketInput(['customer' => 'Trường học Mẫu', 'files' => [UploadedFile::fake()->image('a.png')]]));
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $file = Attachment::firstOrFail();
        $this->get("{$this->url}/tep/{$file->id}")->assertNotFound();
        $this->post($this->url, ['access_code' => '123456']);
        $this->get("{$this->url}/tep/{$file->id}")->assertOk();
        $this->get('/'.$this->customer('Khách sạn Mẫu')->share_token."/tep/{$file->id}")->assertNotFound();
        $file->ticket->update(['status' => 'cancelled']);
        $this->get("{$this->url}/tep/{$file->id}")->assertNotFound();
    }

    public function test_dev_cannot_reach_support_pages(): void
    {
        $this->post($this->url, ['access_code' => '123456']);
        $this->get('/')->assertRedirect('/login');
        $this->post('/tickets/1/status', ['status' => 'done'])->assertRedirect('/login');
    }

    public function test_share_link_is_short(): void
    {
        $this->get('/settings')->assertRedirect('/login');
        $this->get('/renewals')->assertRedirect('/login');
        $this->assertMatchesRegularExpression('~^http://localhost/(?=[a-z]*\d)[2-9a-hjkmnp-z]{8}$~', $this->customer()->shareUrl());
    }

    public function test_support_can_change_the_code(): void
    {
        $this->support()->post('/report/code', ['access_code' => '12ab'])->assertSessionHasErrors('access_code');
        $this->support()->post('/report/code', ['access_code' => '098765'])->assertRedirect('/report');
        $this->assertSame('098765', app(DevAccess::class)->code());
        $this->support()->post('/report/code');
        $this->assertMatchesRegularExpression('/^\d{6}$/', app(DevAccess::class)->code());
    }
}
