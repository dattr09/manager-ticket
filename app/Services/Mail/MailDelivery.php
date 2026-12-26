<?php

namespace App\Services\Mail;

use App\Actions\Tickets\TicketAction;
use App\Models\MailAttempt;
use App\Models\Message;
use App\Models\OutboxEntry;
use App\Services\AttachmentStore;
use App\Services\Notifier;
use App\Support\SecretScrubber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Throwable;

/**
 * Phát một thư trong outbox. Không giữ khóa MySQL khi gọi mạng.
 * Chỉ tự thử lại khi chắc chắn máy chủ thư chưa nhận, còn lại chuyển unknown để người đối chiếu.
 */
class MailDelivery
{
    public function __construct(private readonly OutboundMail $outbound, private readonly AttachmentStore $files, private readonly Notifier $notifier) {}

    public function deliver(int $outboxId): string
    {
        if (config('ticketing.mail.paused')) {
            return 'paused';
        }
        $claimed = OutboxEntry::whereKey($outboxId)->where('state', 'pending')->where('available_at', '<=', now())
            ->update(['state' => 'processing', 'locked_at' => now(), 'attempts' => DB::raw('attempts + 1')]);
        if (! $claimed) {
            return 'skipped';
        }
        $entry = OutboxEntry::with(['message', 'assignment.assignee'])->findOrFail($outboxId);
        $message = $entry->message;
        $started = CarbonImmutable::now();

        if ($reason = $this->outbound->staleReason($message, $entry->assignment)) {
            return $this->finish($entry, $started, 'cancelled', null, $reason);
        }
        if ($reason = $this->blockedByEnvironment($message)) {
            return $this->finish($entry, $started, 'failed', null, $reason);
        }
        $message->update(['state' => 'sending']);

        try {
            $this->send($message);
        } catch (Throwable $e) {
            [$result, $code] = $this->classify($e);
            if ($result === 'retry' && $entry->attempts >= config('ticketing.mail.max_attempts')) {
                $result = 'failed';
            }

            return $this->finish($entry, $started, $result, $code, $this->maskError($e->getMessage()));
        }

        return $this->finish($entry, $started, 'accepted');
    }

    /** Tiến trình chết giữa chừng: không biết thư đã đi hay chưa nên không được phát lại. */
    public function releaseStuck(): int
    {
        $stuck = OutboxEntry::with('message')->where('state', 'processing')->where('locked_at', '<', now()->subMinutes(config('ticketing.mail.stuck_minutes')))->get();
        foreach ($stuck as $entry) {
            $this->finish($entry, $entry->locked_at, 'unknown', null, 'Tiến trình dừng giữa lúc gửi');
        }

        return $stuck->count();
    }

    private function finish(OutboxEntry $entry, CarbonImmutable $started, string $result, ?string $code = null, ?string $error = null): string
    {
        return DB::transaction(function () use ($entry, $started, $result, $code, $error) {
            $locked = OutboxEntry::whereKey($entry->id)->lockForUpdate()->first();
            if ($locked->state !== 'processing') {
                return $locked->state; // Đã được đối chiếu ở nơi khác.
            }
            MailAttempt::create([
                'outbox_id' => $entry->id, 'message_id' => $entry->message_id, 'attempt_no' => MailAttempt::where('outbox_id', $entry->id)->count() + 1,
                'result' => $result, 'response_code' => $code, 'error' => $error, 'started_at' => $started, 'finished_at' => now(),
            ]);
            $message = $entry->message;
            $delays = config('ticketing.mail.retry_minutes');
            [$outboxState, $messageState] = [
                'accepted' => ['done', 'sent'], 'retry' => ['pending', 'queued'], 'failed' => ['failed', 'failed'],
                'unknown' => ['unknown', 'unknown'], 'cancelled' => ['cancelled', 'cancelled'],
            ][$result];
            $locked->update([
                'state' => $outboxState, 'last_error' => $error, 'locked_at' => null,
                'available_at' => $result === 'retry' ? now()->addMinutes($delays[min($locked->attempts, count($delays)) - 1]) : $locked->available_at,
            ]);
            $message->update(['state' => $messageState, 'last_error' => $error] + ($result === 'accepted' ? ['sent_at' => now(), 'delivery_evidence' => 'Máy chủ thư đã chấp nhận'] : []));

            if ($result === 'accepted') {
                $this->outbound->applySent($message, $message->sent_at);
            } elseif ($result !== 'retry') {
                $this->alert($message, $result, $error);
            }

            return $result;
        }, 5);
    }

    private function alert(Message $message, string $result, ?string $error): void
    {
        $text = ['failed' => 'Gửi thư lỗi', 'unknown' => 'Chưa rõ thư đã đi hay chưa', 'cancelled' => 'Thư đã hủy vì hồ sơ thay đổi'][$result];
        foreach ($message->tickets as $ticket) {
            TicketAction::event($ticket, null, 'mail_'.$result, "$text: $error", ['message_id' => $message->id]);
            $this->notifier->send([$ticket->support_owner_id, $message->created_by], 'mail_'.$result, "{$ticket->code}: $text", $error, $ticket);
        }
    }

    private function send(Message $message): void
    {
        Mail::raw($message->body, function ($mail) use ($message) {
            $mail->to($message->to)->subject($message->subject);
            if ($message->cc) {
                $mail->cc($message->cc);
            }
            $headers = $mail->getSymfonyMessage()->getHeaders();
            $headers->addIdHeader('Message-ID', $message->message_id);
            if ($message->in_reply_to) {
                $headers->addIdHeader('In-Reply-To', $message->in_reply_to);
                $headers->addIdHeader('References', array_slice(array_values(array_unique(array_filter([...preg_split('/[\s<>]+/', (string) $message->references), $message->in_reply_to]))), -20));
            }
            foreach ($message->attachments as $file) {
                $mail->attach($this->files->path($file), ['as' => $file->original_name, 'mime' => $file->mime]);
            }
        });
    }

    /** Ngoài production, máy chủ thư thật chỉ được gửi tới danh sách thử. */
    private function blockedByEnvironment(Message $message): ?string
    {
        if (app()->isProduction() || in_array(config('mail.default'), ['log', 'array'], true)) {
            return null;
        }
        $allowed = config('ticketing.mail.allowed_recipients');
        foreach ($this->outbound->recipients($message) as $email) {
            if (! in_array($email, $allowed, true) && ! in_array(strstr($email, '@'), $allowed, true)) {
                return "Môi trường thử không được gửi tới $email. Thêm địa chỉ vào TICKET_MAIL_ALLOWED_RECIPIENTS nếu đây là hộp thư kiểm thử.";
            }
        }

        return null;
    }

    /** @return array{0: string, 1: ?string} */
    private function classify(Throwable $e): array
    {
        if ($e instanceof UnexpectedResponseException && $e->getCode() >= 400) {
            return [$e->getCode() < 500 ? 'retry' : 'failed', (string) $e->getCode()];
        }
        // Chưa mở được kết nối hoặc chưa đăng nhập xong nghĩa là thư chưa rời khỏi hệ thống.
        if ($e instanceof TransportException && preg_match('/Connection could not be established|Failed to authenticate|Unable to connect with STARTTLS/i', $e->getMessage())) {
            return [str_contains($e->getMessage(), 'Failed to authenticate') ? 'failed' : 'retry', null];
        }

        return [$e instanceof TransportException ? 'unknown' : 'failed', null];
    }

    private function maskError(string $error): string
    {
        return mb_substr(SecretScrubber::scrub(preg_replace('/(username|user) "[^"]*"/i', '$1 "[đã che]"', $error))[0], 0, 1000);
    }
}
