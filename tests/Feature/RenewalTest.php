<?php

namespace Tests\Feature;

use App\Mail\RenewalDigest;
use App\Models\Renewal;
use App\Models\Setting;
use Illuminate\Support\Facades\Mail;
use Tests\SupportTestCase;

class RenewalTest extends SupportTestCase
{
    private function only(string $date, int $remind = 30, ?int $cycle = 12): Renewal
    {
        Renewal::query()->delete();

        return $this->customer()->renewals()->create(['kind' => 'domain', 'label' => 'truong.example.com', 'expires_on' => $date, 'remind_days' => $remind, 'cycle_months' => $cycle]);
    }

    public function test_each_milestone_sends_one_mail(): void
    {
        Mail::fake();
        $this->only('2027-02-10');
        $sent = [];
        for ($day = from_vn('2027-01-01 09:00'); $day <= from_vn('2027-02-26 09:00'); $day = $day->addDay()) {
            $this->travelTo($day);
            $before = Mail::sent(RenewalDigest::class)->count();
            $this->artisan('ticket:remind')->assertSuccessful();
            $this->artisan('ticket:remind');
            if (($n = Mail::sent(RenewalDigest::class)->count() - $before) > 0) {
                $sent[vn($day, 'd/m')] = $n;
            }
        }
        $this->assertSame(['11/01' => 1, '27/01' => 1, '03/02' => 1, '07/02' => 1, '09/02' => 1, '10/02' => 1, '11/02' => 1, '18/02' => 1, '25/02' => 1], $sent);
    }

    public function test_mail_goes_to_support_or_to_the_configured_list(): void
    {
        Mail::fake();
        $this->only('2026-12-30');
        $this->artisan('ticket:remind');
        Mail::assertSent(RenewalDigest::class, fn ($m) => $m->hasTo('support@canhcam.example') && $m->hasTo('admin@canhcam.example'));
        $this->support('admin')->post('/settings', ['report_greeting' => 'Chào', 'reminder_emails' => 'khong-phai-email'])->assertSessionHasErrors('reminder_emails');
        $this->support('admin')->post('/settings', ['report_greeting' => 'Chào', 'reminder_emails' => 'a@canhcam.example, b@canhcam.example'])->assertSessionHasNoErrors();
        $this->only('2026-12-30');
        $this->artisan('ticket:remind');
        Mail::assertSent(RenewalDigest::class, fn ($m) => $m->hasTo('a@canhcam.example') && $m->hasTo('b@canhcam.example') && ! $m->hasTo('support@canhcam.example'));
        $this->assertNotNull(Setting::read('last_remind_at'));
    }

    public function test_failed_mail_is_retried(): void
    {
        $renewal = $this->only('2026-12-30');
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP lỗi'));
        try {
            $this->artisan('ticket:remind')->run();
            $this->fail('Phải báo lỗi.');
        } catch (\RuntimeException) {
            $this->assertTrue($renewal->refresh()->needsNotice());
        }
    }

    public function test_extending_moves_the_date_and_restarts_reminders(): void
    {
        Mail::fake();
        $renewal = $this->only('2026-12-31');
        $this->artisan('ticket:remind');
        $this->assertSame(3, $renewal->refresh()->notified_stage);
        $this->assertSame('2027-12-31', $renewal->nextDate());
        $this->support()->post("/renewals/{$renewal->id}/extend", ['expires_on' => '2026-12-31'])->assertSessionHasErrors('expires_on');
        $this->support()->post("/renewals/{$renewal->id}/extend", ['expires_on' => '2027-12-31'])->assertSessionHasNoErrors();
        $this->assertNull($renewal->refresh()->notified_stage);
        $this->assertSame(0, Renewal::due()->count());
    }

    public function test_inactive_items_are_not_reminded(): void
    {
        $this->only('2026-12-20')->customer->update(['is_active' => false]);
        $this->assertSame(0, Renewal::due()->count());
    }

    public function test_mail_renders(): void
    {
        $this->only('2026-12-27');
        $html = (new RenewalDigest(Renewal::due()->with('customer')->get()))->render();
        $this->assertStringContainsString('Quá hạn 1 ngày', $html);
        $this->assertStringContainsString('<td', $html);
    }

    public function test_support_adds_a_renewal(): void
    {
        $this->support()->post('/renewals', ['customer_id' => $this->customer()->id, 'kind' => 'ssl', 'expires_on' => '2027-03-01', 'remind_days' => 14, 'is_active' => 1])->assertRedirect('/renewals');
        $this->assertDatabaseHas('renewals', ['kind' => 'ssl', 'expires_on' => '2027-03-01']);
    }
}
