<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SetPasswordNotification;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Notification;
use Tests\SupportTestCase;

class AccountTest extends SupportTestCase
{
    public function test_login_logout_and_lockout(): void
    {
        $this->post('/login', ['email' => 'support@canhcam.example', 'password' => DemoSeeder::PASSWORD])->assertRedirect('/');
        $this->post('/logout')->assertRedirect('/login');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'support@canhcam.example', 'password' => 'sai']);
        }
        $this->postJson('/login', ['email' => 'support@canhcam.example', 'password' => DemoSeeder::PASSWORD])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_admin_manages_accounts_and_temporary_password_must_change(): void
    {
        $this->support()->post('/settings/users', [])->assertForbidden();
        $this->support('admin')->post('/settings/users', ['name' => 'Mới', 'email' => 'Moi@canhcam.example', 'role' => 'support', 'temporary_password' => 'Tam-thoi-2026', 'is_active' => 1])->assertSessionHasNoErrors();
        $user = User::where('email', 'moi@canhcam.example')->firstOrFail();
        $this->actingAs($user)->get('/')->assertRedirect('/account');
        $this->post('/account/password', ['current_password' => 'Tam-thoi-2026', 'password' => 'Mat-khau-moi-1', 'password_confirmation' => 'Mat-khau-moi-1'])->assertSessionHasNoErrors();
        $this->get('/')->assertOk();
        $user->update(['is_active' => false]);
        $this->actingAs($user->refresh())->get('/')->assertRedirect('/login');
    }

    public function test_admin_cannot_lock_themselves_out(): void
    {
        $admin = User::where('is_admin', true)->firstOrFail();
        $this->support('admin')->post("/settings/users/{$admin->id}", ['name' => 'A', 'email' => $admin->email, 'role' => 'dev', 'is_active' => 1])->assertSessionHasErrors('role');
    }

    public function test_forgot_password_does_not_reveal_accounts(): void
    {
        Notification::fake();
        $a = $this->post('/forgot-password', ['email' => 'support@canhcam.example'])->getSession()->get('success');
        $b = $this->post('/forgot-password', ['email' => 'khong-co@canhcam.example'])->getSession()->get('success');
        $this->assertSame($a, $b);
        Notification::assertSentTimes(SetPasswordNotification::class, 1);
    }

    public function test_two_factor_can_be_required(): void
    {
        config(['ticketing.mfa_required' => true]);
        // Mặc định tắt hẳn, kể cả với tài khoản từng bật.
        $user = User::where('email', 'support@canhcam.example')->firstOrFail();
        $user->forceFill(['mfa_secret' => 'x', 'mfa_confirmed_at' => now()])->save();
        $this->post('/login', ['email' => $user->email, 'password' => DemoSeeder::PASSWORD])->assertRedirect('/');
        $this->get('/account')->assertOk()->assertDontSee('Xác thực hai lớp');
        $this->post('/account/mfa', ['current_password' => DemoSeeder::PASSWORD])->assertNotFound();
        $this->post('/logout');

        config(['ticketing.mfa' => true]);
        $this->post('/login', ['email' => $user->email, 'password' => DemoSeeder::PASSWORD])->assertRedirect('/login/mfa');
        $user->forceFill(['mfa_secret' => null, 'mfa_confirmed_at' => null])->save();
        $this->support()->get('/')->assertRedirect('/account');
        // Dev chỉ cần email và mật khẩu.
        $this->support('an')->get('/viec')->assertOk();
    }

    public function test_admin_creates_a_dev_who_lands_on_the_link_after_changing_password(): void
    {
        $url = '/'.$this->customer('Khách sạn Mẫu')->share_token;
        $input = ['name' => ' châu ', 'email' => 'chau@canhcam.example', 'role' => 'dev', 'temporary_password' => 'Tam-thoi-2026', 'is_active' => 1];
        $this->support('admin')->get('/settings/users/create?role=dev')->assertOk()->assertSee('<option value="Châu">', false)->assertDontSee('<option value="An">', false);
        $this->post('/settings/users', ['name' => 'AN'] + $input)->assertSessionHasErrors('name');
        $this->post('/settings/users', ['name' => 'Châu, An'] + $input)->assertSessionHasErrors('name');
        $this->post('/settings/users', $input)->assertSessionHasNoErrors();
        $this->post('/logout');

        $this->get($url)->assertRedirect('/login');
        $this->post('/login', ['email' => 'chau@canhcam.example', 'password' => 'Tam-thoi-2026'])->assertRedirect($url);
        $this->get($url)->assertRedirect('/account');
        $this->get('/account')->assertOk()->assertDontSee('Xác thực hai lớp');
        $this->post('/account/password', ['current_password' => 'Tam-thoi-2026', 'password' => 'Mat-khau-moi-1', 'password_confirmation' => 'Mat-khau-moi-1'])->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('Khách sạn Mẫu');
    }

    public function test_support_turned_into_dev_loses_admin_and_two_factor(): void
    {
        $user = User::where('email', 'support@canhcam.example')->firstOrFail();
        $user->forceFill(['mfa_secret' => 'x', 'mfa_confirmed_at' => now()])->save();
        $this->support('admin')->post("/settings/users/{$user->id}", ['name' => $user->name, 'email' => $user->email, 'role' => 'dev', 'is_active' => 1])->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame([true, false, null], [$user->is_dev, $user->is_admin, $user->mfa_confirmed_at]);
        $this->actingAs($user)->get('/customers')->assertForbidden();
    }
}
