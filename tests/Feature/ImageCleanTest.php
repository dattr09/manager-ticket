<?php

namespace Tests\Feature;

use App\Models\Attachment;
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
        $this->support()->post('/tickets', $this->ticketInput(['content' => $content, 'files' => [UploadedFile::fake()->image('a.png', 30, 30), UploadedFile::fake()->createWithContent('a.txt', 'chu')]]))->assertSessionHasNoErrors();
        $ticket = Ticket::latest('id')->first();
        $ticket->moveTo($status);
        $ticket->save();

        return $ticket;
    }

    public function test_old_images_of_closed_tickets_are_cleaned_automatically(): void
    {
        $open = $this->ticket('Đang mở', 'dev_done');
        $done = $this->ticket('Đã phản hồi', 'done');
        $cancelled = $this->ticket('Đã hủy', 'cancelled');
        $key = $done->files()->images()->first()->storage_key;
        $this->at('2027-01-27 08:00');
        $this->artisan('ticket:clean-images')->expectsOutputToContain('Đã dọn 0 ảnh');
        $this->at('2027-01-27 09:30');
        $recent = $this->ticket('Mới đóng', 'done');
        $this->app['auth']->forgetGuards();
        $this->artisan('ticket:clean-images')->expectsOutputToContain('Đã dọn 2 ảnh');
        Storage::disk('local')->assertMissing("attachments/$key");
        $this->assertSame([2, 1, 1, 2], array_map(fn (Ticket $t) => $t->files()->count(), [$open, $done, $cancelled, $recent]));
        $this->assertSame(['Tự động dọn 1 ảnh', 'Hệ thống'], [$done->logs()->latest('id')->first()->body, $done->logs()->latest('id')->first()->author()]);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'images_cleaned')->count());
    }

    public function test_only_admin_sees_the_total_and_cleans_by_hand(): void
    {
        $open = $this->ticket('Đang mở', 'doing');
        $done = $this->ticket('Đã phản hồi', 'done');
        $this->support()->post('/settings/clean-images', ['older_than' => 0])->assertForbidden();
        $this->support('admin')->get('/settings')->assertSee('MB, 2 ảnh')->assertSee('Mọi ảnh (1 ảnh')->assertDontSee('Ảnh quá 7 ngày (');
        $this->support('admin')->post('/settings/clean-images', ['older_than' => 1])->assertSessionHasErrors('older_than');
        $this->support('admin')->post('/settings/clean-images', ['older_than' => 0])->assertRedirect('/settings');
        $this->assertSame([2, 1], [$open->files()->count(), $done->files()->count()]);
        $this->assertSame(1, Attachment::images()->count());
    }
}
