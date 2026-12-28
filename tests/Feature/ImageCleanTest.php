<?php

namespace Tests\Feature;

use App\Models\Ticket;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\SupportTestCase;

class ImageCleanTest extends SupportTestCase
{
    /** Một yêu cầu có một ảnh và một tệp văn bản. */
    private function ticket(string $content, string $status): Ticket
    {
        $this->support()->post('/tickets', $this->ticketInput(['content' => $content]))->assertSessionHasNoErrors();
        $ticket = Ticket::latest('id')->first();
        $this->attach($ticket, UploadedFile::fake()->image('a.png', 30, 30), UploadedFile::fake()->createWithContent('a.txt', 'chu'));
        $ticket->moveTo($status);
        $ticket->save();

        return $ticket;
    }

    public function test_automatic_clean_runs_thirty_days_after_the_last_one(): void
    {
        $open = $this->ticket('Đang mở', 'dev_done');
        $done = $this->ticket('Đã phản hồi', 'done');
        $cancelled = $this->ticket('Đã hủy', 'cancelled');
        $key = $done->files()->images()->first()->storage_key;
        // Vừa cập nhật thì chỉ bắt đầu đếm, dù đã có ảnh đủ cũ.
        $this->at('2027-02-01 08:00');
        $this->artisan('ticket:clean-images')->expectsOutputToContain('Chưa tới hạn');
        $this->at('2027-03-03 07:00');
        $this->artisan('ticket:clean-images')->expectsOutputToContain('Chưa tới hạn');
        $recent = $this->ticket('Mới đóng', 'done');
        $this->app['auth']->forgetGuards();
        $this->at('2027-03-03 09:00');
        $this->artisan('ticket:clean-images')->expectsOutputToContain('Đã dọn 2 ảnh');
        Storage::disk('local')->assertMissing("attachments/$key");
        $this->assertSame([2, 1, 1, 2], array_map(fn (Ticket $t) => $t->files()->count(), [$open, $done, $cancelled, $recent]));
        $this->assertSame(['Tự động dọn 1 ảnh', 'Hệ thống'], [$done->logs()->latest('id')->first()->body, $done->logs()->latest('id')->first()->author()]);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'images_cleaned')->count());
        $this->artisan('ticket:clean-images')->expectsOutputToContain('lần dọn kế tiếp: 09:00 02/04/2027');
    }

    public function test_admin_cleans_images_older_than_ten_days_and_restarts_the_count(): void
    {
        $open = $this->ticket('Đang mở', 'doing');
        $old = $this->ticket('Đã phản hồi', 'done');
        $this->support('admin')->get('/settings')->assertSee('MB, 2 ảnh')->assertSee('Dọn 0 ảnh ngay')->assertSee('27/01/2027');
        $this->at('2027-01-05 09:00');
        $recent = $this->ticket('Còn mới', 'done');
        $this->at('2027-01-08 09:00');
        $this->support()->post('/settings/clean-images')->assertForbidden();
        $this->support('admin')->get('/settings')->assertSee('Dọn 1 ảnh ngay');
        $this->support('admin')->post('/settings/clean-images')->assertRedirect('/settings');
        $this->assertSame([2, 1, 2], array_map(fn (Ticket $t) => $t->files()->count(), [$open, $old, $recent]));
        $this->support('admin')->get('/settings')->assertSee('Dọn 0 ảnh ngay')->assertSee('09:00 08/01/2027')->assertSee('07/02/2027');
    }

    public function test_settings_tell_whether_the_schedule_is_running(): void
    {
        $this->support('admin')->get('/settings')->assertSee('Lịch chạy nền chưa hoạt động');
        $this->artisan('schedule:run');
        $this->support('admin')->get('/settings')->assertSee('Lịch chạy nền: đang hoạt động');
        $this->at('2026-12-28 09:10');
        $this->support('admin')->get('/settings')->assertSee('Lịch chạy nền chưa hoạt động');
    }
}
