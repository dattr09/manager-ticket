<?php

namespace Tests;

use App\Models\Category;
use App\Models\Mailbox;
use App\Models\Message;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteDomain;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Throwable;

/** Dữ liệu mẫu, đồng hồ cố định và các thao tác qua HTTP dùng chung cho ca nghiệp vụ. */
abstract class TicketTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->at('2026-12-14 09:00'); // Thứ Hai, trong giờ làm việc.
        $this->seed(DemoSeeder::class);
    }

    /** Đặt đồng hồ theo giờ Việt Nam. */
    protected function at(string $time): void
    {
        Carbon::setTestNow();
        $this->travelTo(from_vn($time));
    }

    protected function user(string $name): User
    {
        return User::where('email', "$name@canhcam.example")->firstOrFail();
    }

    protected function site(string $domain): Website
    {
        return WebsiteDomain::where('domain', $domain)->firstOrFail()->website;
    }

    protected function newTicketInput(array $data = []): array
    {
        $site = $this->site($data['domain'] ?? 'shop.example.com');
        $category = Category::where('code', $data['category'] ?? 'W01')->firstOrFail();
        unset($data['domain'], $data['category']);

        return $data + [
            'website_id' => $site->id, 'customer_id' => $site->customer_id, 'category_id' => $category->id, 'environment' => 'production', 'source' => 'email',
            'sender_name' => 'Anh Minh', 'sender_email' => 'lienhe@example.com', 'subject' => 'Trang con báo 404', 'description' => 'Trang chủ vào được, trang con báo 404.',
            'received_at' => vn_input(now()), 'impact' => 'feature', 'urgency' => 'now', 'priority' => config('ticketing.priority_matrix.feature.now'),
            'scope_status' => 'maintenance', 'next_action' => 'Kiểm tra', 'next_action_at' => vn_input(now()->addHour()),
        ];
    }

    protected function createTicket(array $data = [], string $as = 'support'): Ticket
    {
        $response = $this->actingAs($this->user($as))->postJson('/tickets', $this->newTicketInput($data))->assertCreated();

        return Ticket::where('code', $response->json('ticket_code'))->firstOrFail();
    }

    /** Chạy một lệnh nghiệp vụ với phiên bản hiện tại và kiểm mã trả về. */
    protected function command(string $as, Ticket $ticket, string $action, array $data = [], int $status = 200)
    {
        $response = $this->actingAs($this->user($as))->postJson("/tickets/{$ticket->code}/$action", $data + ['expected_version' => $ticket->fresh()->version]);
        $response->assertStatus($status);
        $ticket->refresh();

        return $response;
    }

    protected function assign(Ticket $ticket, string $team, string $to, array $data = [], int $status = 200)
    {
        return $this->command('support', $ticket, 'assign', $data + ['team_id' => Team::where('code', $team)->value('id'), 'assignee_id' => $this->user($to)->id, 'handover' => 'Đã kiểm tra hai URL.', 'notify_email' => true], $status);
    }

    protected function work(Ticket $ticket, string $team = 'WP_LARAVEL', string $who = 'wp'): Ticket
    {
        $this->assign($ticket, $team, $who);
        $this->command($who, $ticket, 'accept');
        $this->command($who, $ticket, 'start');

        return $ticket;
    }

    protected function submit(Ticket $ticket, string $who = 'wp', ?array $items = null, int $status = 200)
    {
        $ticket->load('items.checklist');
        foreach ($ticket->items->flatMap->checklist->reject->isSettled() as $step) {
            $this->command($who, $ticket, 'checklist', ['operation' => 'done', 'checklist_id' => $step->id]);
        }

        return $this->command($who, $ticket, 'submit-test', ['changes' => 'Sửa rewrite', 'how_to_test' => 'Mở /san-pham', 'environment' => 'production', 'build_ref' => 'abc123',
            'reviewer_id' => $this->user('tester')->id, 'item_ids' => $items ?? $ticket->items->where('status', '<>', 'withdrawn')->pluck('id')->values()->all()], $status);
    }

    protected function recordRun(Ticket $ticket, int $itemId, string $result = 'pass', string $environment = 'production', int $status = 200)
    {
        return $this->command('tester', $ticket, 'test-runs', ['item_id' => $itemId, 'environment' => $environment, 'actual' => 'Đã mở trang', 'result' => $result, 'evidence' => 'https://shop.example.com/san-pham trả 200'], $status);
    }

    /** Đưa ticket mới tới bước chờ Support phản hồi. */
    protected function ready(array $data = []): Ticket
    {
        $ticket = $this->work($this->createTicket($data));
        $this->submit($ticket);
        $ticket->items->each(fn ($i) => $this->recordRun($ticket, $i->id));
        $this->command('tester', $ticket, 'pass-test');
        $this->assertSame('READY_TO_REPLY', $ticket->status->value);

        return $ticket;
    }

    protected function draft(Ticket $ticket, string $kind = 'result', array $data = []): array
    {
        return $this->actingAs($this->user('support'))->postJson("/tickets/{$ticket->code}/messages/preview", $data + [
            'kind' => $kind, 'to' => 'lienhe@example.com', 'subject' => "[Cánh Cam] - [{$ticket->code}] {$ticket->subject}", 'body' => 'Chào anh Minh, trang con đã hoạt động.',
        ])->assertCreated()->json();
    }

    protected function send(Ticket $ticket, string $kind = 'result', array $data = [], int $status = 200): Message
    {
        $draft = $this->draft($ticket, $kind, $data);
        $this->actingAs($this->user('support'))->postJson("/tickets/{$ticket->code}/messages/send", ['message_id' => $draft['message_id'], 'draft_stamp' => $draft['draft_stamp'], 'confirmed' => true, 'accept_warnings' => true])->assertStatus($status);
        $ticket->refresh();

        return Message::findOrFail($draft['message_id']);
    }

    protected function inbound(array $data = [], ?Ticket $ticket = null, string $purpose = 'supplement'): Message
    {
        $response = $this->actingAs($this->user('support'))->postJson('/inbox/messages', $data + [
            'mailbox_id' => Mailbox::value('id'), 'received_at' => vn_input(now()), 'from_email' => 'lienhe@example.com', 'subject' => 'Re: Trang con 404', 'body' => 'Nội dung '.uniqid(), 'website_id' => $this->site('shop.example.com')->id,
        ])->assertCreated();
        $message = Message::findOrFail($response->json('message_id'));
        if ($ticket) {
            $this->postJson("/inbox/messages/{$message->id}/link", ['ticket_code' => $ticket->code, 'purpose' => $purpose])->assertOk();
            $ticket->refresh();
        }

        return $message->refresh();
    }

    /** Thay máy chủ thư bằng một bản luôn báo lỗi đã cho. null là gửi được. */
    protected function mailFails(?Throwable $error): void
    {
        if ($error === null) {
            config(['mail.default' => 'array']);

            return;
        }
        config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'broken'], 'ticketing.mail.allowed_recipients' => ['@example.com', '@canhcam.example']]);
        Mail::purge('broken');
        Mail::extend('broken', fn () => new class($error) extends AbstractTransport
        {
            public function __construct(private readonly Throwable $error)
            {
                parent::__construct();
            }

            protected function doSend(SentMessage $message): void
            {
                throw $this->error;
            }

            public function __toString(): string
            {
                return 'broken';
            }
        });
    }

    protected function mailbox(): Collection
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages();
    }
}
