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
        $this->support('admin')->post('/settings/users', ['name' => 'Mới', 'email' => 'Moi@canhcam.example', 'temporary_password' => 'Tam-thoi-2026', 'is_active' => 1])->assertSessionHasNoErrors();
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
        $this->support('admin')->post("/settings/users/{$admin->id}", ['name' => 'A', 'email' => $admin->email, 'is_active' => 1])->assertSessionHasErrors('is_admin');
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
        $this->support()->get('/')->assertRedirect('/account');
    }
}
