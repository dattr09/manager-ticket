<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use PragmaRX\Google2FA\Google2FA;
use Tests\TicketTestCase;

/** U18, U19, đăng nhập và mở mọi trang theo vai trò. */
class AccessTest extends TicketTestCase
{
    private function upload(string $as, string $code, UploadedFile $file)
    {
        return $this->actingAs($this->user($as))->post("/tickets/$code/attachments", ['files' => [$file], 'scope' => 'internal'], ['Accept' => 'application/json']);
    }

    public function test_u18_khong_lo_du_lieu_khach_khac(): void
    {
        $ticket = $this->createTicket(['domain' => 'corp.example.com', 'subject' => 'Bí mật khách B']);
        $this->upload('support', $ticket->code, UploadedFile::fake()->image('hop-dong-b.png'))->assertOk();
        $file = Attachment::latest('id')->first();
        $message = $this->inbound(['website_id' => $ticket->website_id]);

        $b = $this->actingAs($this->user('support.b'));
        $b->get("/tickets/{$ticket->code}")->assertNotFound();
        $b->get("/attachments/{$file->id}/download")->assertNotFound();
        $b->postJson("/tickets/{$ticket->code}/notes", ['body' => 'x'])->assertNotFound();
        $b->get("/customers/{$ticket->customer_id}")->assertNotFound();
        $b->get("/websites/{$ticket->website_id}")->assertNotFound();
        $b->get("/inbox/messages/{$message->id}")->assertNotFound();
        foreach (["/tickets?view=all&q={$ticket->code}", '/tickets?view=all&q=corp.example.com', '/tickets?view=all&customer='.$ticket->customer_id, '/', '/calendar', '/customers', '/inbox', '/reports/tickets?from=2026-12-01&to=2026-12-31'] as $url) {
            $b->get($url)->assertOk()->assertDontSee('Bí mật khách B')->assertDontSee('corp.example.com</a>', false)->assertDontSee('Công ty B');
        }
        $b->post('/reports/exports', ['format' => 'client', 'previewed' => 1, 'customer' => (string) $ticket->customer_id, 'from' => '2026-12-01', 'to' => '2026-12-31'])->assertNotFound();
        $csv = $b->post('/reports/exports', ['format' => 'internal', 'from' => '2026-12-01', 'to' => '2026-12-31'])->assertOk()->streamedContent();
        $this->assertStringNotContainsString('corp.example.com', $csv);
        $this->actingAs($this->user('support'))->get("/attachments/{$file->id}/download")->assertOk();
    }

    public function test_u18_nguoi_xu_ly_chi_thay_viec_duoc_giao(): void
    {
        $ticket = $this->createTicket();
        $this->actingAs($this->user('wp'))->get("/tickets/{$ticket->code}")->assertNotFound();
        $this->assign($ticket, 'WP_LARAVEL', 'wp');
        $this->actingAs($this->user('wp'))->get("/tickets/{$ticket->code}")->assertOk();
        $this->assign($ticket, 'INFRA', 'infra');
        $this->actingAs($this->user('wp'))->get("/tickets/{$ticket->code}")->assertNotFound();
        $this->user('support')->customerAccess()->delete();
        $this->actingAs($this->user('support'))->get("/tickets/{$ticket->code}")->assertNotFound();
    }

    public function test_u19_tu_choi_tep_sai_dinh_dang_va_giu_tep_chua_quet(): void
    {
        $code = $this->createTicket()->code;
        $this->upload('support', $code, UploadedFile::fake()->createWithContent('anh.png', '<?php echo 1;'))->assertStatus(422);
        $this->upload('support', $code, UploadedFile::fake()->create('x.exe', 10))->assertStatus(422);
        $this->upload('support', $code, UploadedFile::fake()->create('lon.pdf', 11000))->assertStatus(422);
        config(['ticketing.attachments.scanner' => 'clamav', 'ticketing.attachments.clamav_binary' => '/khong/co', 'queue.default' => 'null']);
        $this->upload('support', $code, UploadedFile::fake()->image('cho-quet.png'))->assertOk();
        $file = Attachment::latest('id')->first();
        $this->assertSame('pending', $file->scan_state);
        $this->get("/attachments/{$file->id}/download")->assertForbidden();
        $file->update(['scope' => 'customer']);
        $draft = $this->draft($file->ticket, 'progress', ['attachment_ids' => [$file->id]]);
        $this->assertStringContainsString('chưa kiểm tra xong', implode(' ', $draft['errors']));
    }

    public function test_dang_nhap_khoa_sau_nam_lan_sai_va_khoa_tai_khoan(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'wp@canhcam.example', 'password' => 'sai'])->assertSessionHasErrors('email');
        }
        $this->postJson('/login', ['email' => 'wp@canhcam.example', 'password' => 'CanhCam-Demo-2026'])->assertStatus(429);
        $this->assertSame(5, AuditLog::where('action', 'login_failed')->count());
        $this->travel(16)->minutes();
        $this->post('/login', ['email' => 'wp@canhcam.example', 'password' => 'CanhCam-Demo-2026'])->assertRedirect('/');
        $this->assertAuthenticated();
        $this->user('wp')->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();
        $this->get('/my-work')->assertRedirect('/login');
    }

    public function test_quan_tri_bat_buoc_bat_xac_thuc_hai_lop(): void
    {
        config(['ticketing.mfa_required_roles' => ['admin']]);
        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/admin/users')->assertRedirect('/account');
        $this->post('/account/mfa', ['current_password' => 'CanhCam-Demo-2026'])->assertRedirect();
        $secret = $admin->fresh()->mfa_secret;
        $this->post('/account/mfa/confirm', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertSessionHasNoErrors();
        $this->assertNotNull($admin->fresh()->mfa_confirmed_at);
        $this->post('/logout');
        $this->post('/login', ['email' => $admin->email, 'password' => 'CanhCam-Demo-2026'])->assertRedirect('/login/mfa');
        $this->assertGuest();
        $this->post('/login/mfa', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_moi_vai_tro_mo_duoc_trang_cua_minh_va_bi_chan_trang_khac(): void
    {
        $common = ['/account', '/notifications'];
        $work = ['/', '/my-work', '/tickets', '/calendar'];
        $support = [...$work, '/tickets/create', '/inbox', '/inbox/create', '/customers', '/reports', '/reports/client'];
        $admin = ['/admin/users', '/admin/users/create', '/admin/teams', '/admin/roles', '/admin/sla', '/admin/catalog', '/admin/system', '/admin/audit'];
        $matrix = [
            'support' => [$support, $admin], 'wp' => [$work, ['/inbox', '/tickets/create', '/reports/client', ...$admin]],
            'tester' => [$work, ['/inbox', '/tickets/create', ...$admin]], 'report' => [['/reports', '/reports/tickets'], ['/tickets', '/inbox', '/customers', ...$admin]],
            'pm' => [[...$work, '/reports'], $admin], 'admin' => [$admin, ['/tickets', '/inbox']],
        ];
        foreach ($matrix as $name => [$allowed, $denied]) {
            $this->actingAs($this->user($name));
            foreach ([...$common, ...$allowed] as $url) {
                $this->assertSame(200, $this->get($url)->status(), "$name $url");
            }
            foreach ($denied as $url) {
                $this->assertSame(403, $this->get($url)->status(), "$name $url");
            }
        }
    }

    public function test_quan_tri_tao_tai_khoan_va_khong_tu_khoa_minh(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->postJson('/admin/users', ['name' => 'Người mới', 'email' => 'moi@canhcam.example', 'is_active' => 1, 'email_verified' => 1, 'temporary_password' => 'Tam-Thoi-2026', 'roles' => ['handler'], 'teams' => [Team::value('id')]])->assertSuccessful();
        $new = User::where('email', 'moi@canhcam.example')->first();
        $this->assertTrue($new->must_change_password);
        $this->actingAs($new)->get('/my-work')->assertRedirect('/account');
        $this->actingAs($admin)->postJson("/admin/users/{$admin->id}", ['name' => $admin->name, 'email' => $admin->email, 'is_active' => 0, 'roles' => ['admin']])->assertStatus(422);
    }

    public function test_nhat_ky_khong_sua_xoa_duoc(): void
    {
        $event = $this->createTicket()->events()->first();
        $this->expectException(\LogicException::class);
        $event->update(['summary' => 'đổi']);
    }

    public function test_dau_bao_mat_co_tren_moi_trang(): void
    {
        $this->get('/login')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Security-Policy');
    }
}
