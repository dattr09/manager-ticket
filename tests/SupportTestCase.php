<?php

namespace Tests;

use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AttachmentStore;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

abstract class SupportTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->at('2026-12-28 09:00');
        $this->seed(DemoSeeder::class);
    }

    /** Đặt đồng hồ theo giờ Việt Nam. */
    protected function at(string $time): void
    {
        $this->travelTo(from_vn($time));
    }

    protected function support(string $name = 'support'): static
    {
        return $this->actingAs(User::where('email', "$name@canhcam.example")->firstOrFail());
    }

    protected function customer(string $name = 'Trường học Mẫu'): Customer
    {
        return Customer::where('name', $name)->firstOrFail();
    }

    /** Tệp đã lưu từ khi biểu mẫu còn nhận tệp. */
    protected function attach(Ticket $ticket, UploadedFile ...$files): void
    {
        foreach ($files as $file) {
            app(AttachmentStore::class)->store($file, User::firstOrFail(), ['ticket_id' => $ticket->id]);
        }
    }

    /** Trường ngoài phần chung được đưa vào ý đầu tiên. */
    protected function ticketInput(array $data = []): array
    {
        $form = array_intersect_key($data, ['customer' => 1, 'customer_name' => 1, 'source' => 1, 'items' => 1]);

        return $form + ['customer' => 'Khách Mới', 'source' => 'zalo', 'items' => [array_diff_key($data, $form) + ['content' => 'Đổi logo']]];
    }

    protected function editInput(Ticket $ticket, array $data = []): array
    {
        return $data + ['version' => $ticket->updated_at->timestamp, 'content' => $ticket->content, 'source' => $ticket->source, 'received_on' => $ticket->received_on->format('Y-m-d'),
            'deadline' => $ticket->deadline?->format('Y-m-d'), 'status' => $ticket->status, 'assignee' => $ticket->assignee, 'dev_group_id' => $ticket->dev_group_id];
    }
}
