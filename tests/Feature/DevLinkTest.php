<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\User;
use App\Services\RenewalReminder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\SupportTestCase;

/** Trong dữ liệu mẫu: An là dev của Trường học Mẫu, Bình là dev của Khách sạn Mẫu. */
class DevLinkTest extends SupportTestCase
{
    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->url = '/'.$this->customer()->share_token;
    }

    private function dev(string $name = 'an'): static
    {
        return $this->support($name);
    }

    public function test_login_is_needed_before_anything_is_shown(): void
    {
        $this->get($this->url)->assertRedirect('/login');
        $this->get('/2222abcd')->assertRedirect('/login');
        $this->get('/viec')->assertRedirect('/login');
        $this->postJson("{$this->url}/tai-khoan")->assertUnauthorized();
        $this->post("{$this->url}/y/1/done")->assertRedirect('/login');
        $this->assertSame('doing', $this->customer()->tickets()->where('number', 1)->value('status'));
        $this->dev()->get('/2222abcd')->assertNotFound();
    }

    public function test_dev_opens_only_assigned_customers(): void
    {
        $this->dev()->get($this->url)->assertOk()->assertSee('Trường học Mẫu')->assertSee('id="y1"', false)->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag');
        $this->dev('binh')->get($this->url)->assertForbidden()->assertSee('Bạn chưa được giao khách này')->assertDontSee('Trường học Mẫu');
        $this->postJson("{$this->url}/tai-khoan")->assertForbidden();
        $this->post("{$this->url}/y/1/done")->assertForbidden();
        $this->assertSame('doing', $this->customer()->tickets()->where('number', 1)->value('status'));
        $this->support()->get($this->url)->assertOk();
    }

    public function test_being_assigned_an_open_ticket_also_opens_the_customer(): void
    {
        $ticket = $this->customer()->tickets()->where('number', 2)->first();
        $ticket->update(['assignee' => '  BÌNH ']);
        $this->dev('binh')->get($this->url)->assertOk();
        // Tên khác dấu là người khác, dù cơ sở dữ liệu coi như nhau.
        $ticket->update(['assignee' => 'Binh']);
        $this->get($this->url)->assertForbidden();
        // Xong hẳn thì quyền mở phiếu cũng hết.
        $ticket->update(['assignee' => 'Bình', 'status' => 'done']);
        $this->get($this->url)->assertForbidden();
        $this->customer()->update(['devs' => 'An, Bình']);
        $this->get($this->url)->assertOk();
    }

    public function test_home_lists_own_work_and_customers(): void
    {
        $this->customer()->tickets()->where('number', 2)->update(['assignee' => null]);
        $page = $this->dev()->get('/viec')->assertOk()->assertSee('Trường học Mẫu')->assertDontSee('Khách sạn Mẫu')->assertDontSee('Nhắc hạn');
        $this->assertSame([1], $page->viewData('mine')->pluck('number')->values()->all());
        $this->assertSame([2], $page->viewData('free')->pluck('number')->values()->all());
        $this->customer()->update(['is_active' => false]);
        $this->get('/viec')->assertOk()->assertDontSee('Trường học Mẫu');
        $this->support()->get('/viec')->assertRedirect('/');
    }

    public function test_accounts_are_sent_only_on_request_and_logged_by_name(): void
    {
        $this->dev()->get($this->url)->assertDontSee('day-la-du-lieu-gia');
        $this->assertStringContainsString('day-la-du-lieu-gia', $this->post("{$this->url}/tai-khoan")->assertOk()->json('accounts'));
        $this->assertSame([User::where('name', 'An')->value('id')], DB::table('audit_logs')->where('action', 'accounts_viewed_by_dev')->pluck('user_id')->all());
    }

    public function test_accounts_are_closed_once_dev_has_nothing_left_to_do(): void
    {
        $this->dev()->get($this->url)->assertSee('Hiện tài khoản');
        $this->customer()->tickets()->whereIn('status', config('ticketing.report_statuses'))->update(['status' => 'dev_done']);
        $this->get($this->url)->assertOk()->assertDontSee('Hiện tài khoản');
        $this->post("{$this->url}/tai-khoan")->assertForbidden();
        // Support trả lại thì xem lại được.
        $this->customer()->tickets()->where('number', 1)->update(['status' => 'doing']);
        $this->post("{$this->url}/tai-khoan")->assertOk();
    }

    public function test_dev_marks_done_and_support_replies(): void
    {
        $ticket = $this->customer()->tickets()->where('number', 1)->first();
        $this->dev()->post("{$this->url}/y/1/done", ['done_note' => 'Đã nối CRM', 'dev_name' => 'Người khác'])->assertRedirect($this->url);
        $ticket->refresh();
        $this->assertSame(['dev_done', 'An'], [$ticket->status, $ticket->dev_done_by]);
        $this->assertStringEndsWith('28/12 Đã nối CRM', $ticket->dev_note);
        $log = $ticket->logs()->latest('id')->first();
        $this->assertSame(['Bấm Done: Đã nối CRM', 'An'], [$log->body, $log->author()]);
        // Ý đã xong nằm dưới ý còn phải làm.
        $this->get($this->url)->assertSee('An báo xong')->assertSeeInOrder(['id="y2"', 'Đã báo xong (2)', 'id="y1"', 'id="y4"'], false);

        $this->support()->get('/replies')->assertOk()->assertSee('Trường học Mẫu')->assertSee('An báo xong');
        $this->post('/replies', ['ids' => [$ticket->id], 'to' => 'doing', 'reason' => 'Form còn lỗi']);
        $ticket->refresh();
        $this->assertSame(['doing', null, null], [$ticket->status, $ticket->dev_done_at, $ticket->dev_done_by]);
        $this->assertStringContainsString('Trả lại: Form còn lỗi', $ticket->support_note);

        $this->dev()->post("{$this->url}/y/1/done");
        $this->support()->post('/replies', ['ids' => [$ticket->id], 'to' => 'done'])->assertRedirect('/replies');
        $this->assertSame('done', $ticket->refresh()->status);
        $this->assertNotNull($ticket->done_at);
        // Support đã phản hồi khách thì dev không mở lại được nữa.
        $this->dev()->post("{$this->url}/y/1/undo")->assertSessionHas('warning');
        $this->assertSame('done', $ticket->refresh()->status);
    }

    public function test_dev_can_undo_a_mistaken_done(): void
    {
        $this->dev()->post("{$this->url}/y/2/done");
        $this->post("{$this->url}/y/2/undo")->assertSessionHas('success');
        $this->assertSame('doing', $this->customer()->tickets()->where('number', 2)->value('status'));
        $this->post("{$this->url}/y/99/done")->assertNotFound();
    }

    public function test_locked_account_replaced_link_and_inactive_customer_stop_working(): void
    {
        $customer = $this->customer();
        $customer->update(['is_active' => false]);
        $this->dev()->get($this->url)->assertNotFound();
        $customer->update(['is_active' => true]);
        $this->support()->post("/customers/{$customer->id}/share")->assertRedirect();
        $this->dev()->get($this->url)->assertNotFound();
        $new = '/'.$customer->refresh()->share_token;
        $this->get($new)->assertOk();
        User::where('name', 'An')->update(['is_active' => false]);
        $this->dev()->get($new)->assertRedirect('/login');
    }

    public function test_files_need_access_and_belong_to_the_link(): void
    {
        $this->support()->post('/tickets', $this->ticketInput(['customer' => 'Trường học Mẫu', 'files' => [UploadedFile::fake()->image('a.png')]]));
        $file = Attachment::firstOrFail();
        $other = '/'.$this->customer('Khách sạn Mẫu')->share_token;
        $this->dev('binh')->get("{$this->url}/tep/{$file->id}")->assertForbidden();
        $this->get("$other/tep/{$file->id}")->assertNotFound();
        $this->dev()->get("{$this->url}/tep/{$file->id}")->assertOk();
        $file->ticket->update(['status' => 'cancelled']);
        $this->get("{$this->url}/tep/{$file->id}")->assertNotFound();
    }

    public function test_dev_cannot_reach_any_support_page(): void
    {
        $this->dev()->get('/')->assertRedirect('/viec');
        // Mọi đường dẫn mới cũng phải bị chặn, trừ các đường dẫn liệt kê ở đây.
        $open = ['logout', 'account.show', 'account.password', 'account.sessions', 'dev.home', 'dev.show', 'dev.accounts', 'dev.done', 'dev.undo', 'dev.file', 'tickets.index'];
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            if (! in_array('auth', $route->gatherMiddleware(), true) || in_array($route->getName(), $open, true)) {
                continue;
            }
            $this->assertContains('support', $route->gatherMiddleware(), $route->uri());
            $checked++;
        }
        $this->assertGreaterThan(30, $checked);
        foreach (['/customers', "/customers/{$this->customer()->id}/accounts", '/tickets/1', '/report', '/renewals', '/settings'] as $page) {
            $this->get($page)->assertForbidden();
        }
        $this->post('/tickets/1/status', ['status' => 'done'])->assertForbidden();
        $this->post('/account/mfa', ['current_password' => 'x'])->assertForbidden();
    }

    public function test_devs_are_kept_out_of_support_lists(): void
    {
        $this->assertSame(['admin@canhcam.example', 'support@canhcam.example'], app(RenewalReminder::class)->recipients());
        $people = $this->support()->get('/tickets/create?customer='.$this->customer()->id)->assertOk()->viewData('people');
        $this->assertSame(['An'], $people['Dev của khách']);
        $this->assertSame(['Bình'], $people['Dev khác']);
        $this->assertNotContains('An', $people['Team Support']);
        // Nhắc Support khi dev của khách chưa có tài khoản.
        $this->get('/customers/'.$this->customer('Khách sạn Mẫu')->id)->assertSee('Chưa có tài khoản đăng nhập: Châu');
        $this->get('/customers/'.$this->customer()->id)->assertDontSee('Chưa có tài khoản đăng nhập');
    }

    public function test_share_link_is_short(): void
    {
        $this->get('/settings')->assertRedirect('/login');
        $this->get('/renewals')->assertRedirect('/login');
        $this->assertMatchesRegularExpression('~^http://localhost/(?=[a-z]*\d)[2-9a-hjkmnp-z]{8}$~', $this->customer()->shareUrl());
    }
}
