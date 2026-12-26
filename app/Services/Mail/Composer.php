<?php

namespace App\Services\Mail;

use App\Enums\TicketStatus;
use App\Exceptions\BusinessException;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Idempotency;
use App\Support\SecretScrubber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Soạn nháp, xem trước và xác nhận gửi thư khách hoặc đối tác. */
class Composer
{
    public function __construct(private readonly OutboundMail $outbound, private readonly Idempotency $idempotency) {}

    public function saveDraft(User $user, Ticket $ticket, array $data, ?Message $draft = null): Message
    {
        $this->authorize($user, $ticket);
        if ($draft && ($draft->state !== 'draft' || ! $draft->tickets()->whereKey($ticket->id)->exists())) {
            throw BusinessException::conflict('Thư này không còn là bản nháp.');
        }
        $extra = $this->extraTickets($user, $ticket, $data);
        [$data] = SecretScrubber::scrubArray($data);
        $parent = ! empty($data['reply_to_id']) ? $ticket->messages()->where('messages.id', $data['reply_to_id'])->first() : null;

        return DB::transaction(function () use ($user, $ticket, $data, $draft, $extra, $parent) {
            $draft ??= new Message(['direction' => 'out', 'state' => 'draft', 'message_id' => $this->outbound->newMessageId(), 'created_by' => $user->id]);
            $draft->fill([
                'kind' => $data['kind'], 'to' => $this->emails($data['to'] ?? ''), 'cc' => $this->emails($data['cc'] ?? ''),
                'subject' => $data['subject'], 'body' => $data['body'], 'customer_id' => $ticket->customer_id, 'website_id' => $ticket->website_id,
                'in_reply_to' => $parent?->message_id, 'references' => $parent ? trim($parent->references.' '.$parent->message_id) : null,
            ])->save();
            $draft->attachments()->sync($ticket->attachments()->whereIn('id', $data['attachment_ids'] ?? [])->pluck('id'));
            $draft->ticketLinks()->delete();
            foreach ([$ticket, ...$extra] as $target) {
                $this->outbound->attach($target, $draft, $data['kind']);
            }

            return $draft;
        });
    }

    /** @return array{errors: list<string>, warnings: list<string>} */
    public function review(Message $draft): array
    {
        $errors = $warnings = [];
        foreach ($draft->tickets as $ticket) {
            $review = $this->outbound->review($ticket, $draft);
            $errors = [...$errors, ...$review['errors']];
            $warnings = [...$warnings, ...$review['warnings']];
        }

        return ['errors' => array_values(array_unique($errors)), 'warnings' => array_values(array_unique($warnings))];
    }

    public function send(User $user, Ticket $ticket, Message $draft, array $data, ?string $key): array
    {
        return $this->idempotency->run($user, 'message.send', $key, ['message' => $draft->id] + $data, function () use ($user, $ticket, $draft, $data) {
            $tickets = $this->lockTickets($user, $draft);
            if (! $tickets->contains('id', $ticket->id)) {
                abort(404);
            }
            if (isset($data['draft_stamp']) && $data['draft_stamp'] !== self::stamp($draft->fresh())) {
                throw BusinessException::conflict('Bản nháp đã đổi sau khi bạn xem trước. Hãy xem lại trước khi gửi.');
            }
            $review = $this->review($draft->fresh());
            if ($review['errors']) {
                throw new BusinessException('Chưa thể gửi thư.', 422, $review['errors']);
            }
            if ($review['warnings'] && empty($data['accept_warnings'])) {
                throw new BusinessException('Hãy xác nhận đã kiểm tra các cảnh báo người nhận.', 422, $review['warnings']);
            }
            if (! empty($data['external'])) {
                $this->outbound->recordExternal($tickets, $draft, $user, from_vn($data['sent_at']), $data['evidence']);

                return ['message' => 'Đã ghi nhận thư đã gửi từ hộp thư.', 'state' => 'sent'];
            }
            $this->outbound->queue($tickets, $draft, $user);

            return ['message' => 'Thư đang chờ gửi.', 'state' => 'queued'];
        });
    }

    /** Chạy thao tác đối chiếu trên thư đã gửi, sau khi khóa các ticket liên quan. */
    public function manage(User $user, Message $message, \Closure $operation): void
    {
        DB::transaction(function () use ($user, $message, $operation) {
            $this->lockTickets($user, $message);
            $operation(Message::whereKey($message->id)->lockForUpdate()->firstOrFail());
        });
    }

    public static function stamp(Message $draft): string
    {
        return hash('sha256', json_encode([$draft->kind, $draft->to, $draft->cc, $draft->subject, $draft->body, $draft->attachments()->orderBy('attachments.id')->pluck('attachments.id'), $draft->ticketLinks()->orderBy('ticket_id')->pluck('ticket_id')]));
    }

    private function lockTickets(User $user, Message $message): Collection
    {
        $tickets = Ticket::whereIn('id', $message->ticketLinks()->pluck('ticket_id'))->orderBy('id')->lockForUpdate()->get();
        foreach ($tickets as $ticket) {
            $this->authorize($user, $ticket);
        }

        return $tickets;
    }

    private function authorize(User $user, Ticket $ticket): void
    {
        if (! $ticket->isVisibleTo($user)) {
            abort(404);
        }
        if (! $user->allows('tickets.reply')) {
            throw new AuthorizationException('Chỉ Support được gửi thư khách và đối tác.');
        }
        if ($ticket->status === TicketStatus::Cancelled) {
            throw BusinessException::conflict('Ticket đã hủy.');
        }
    }

    /** Một thư kết quả tính cho nhiều mã: phải chọn rõ từng mã, cùng khách. @return list<Ticket> */
    private function extraTickets(User $user, Ticket $ticket, array $data): array
    {
        $codes = array_diff(array_filter(preg_split('/[\s,;]+/', strtoupper($data['extra_codes'] ?? ''))), [$ticket->code]);
        if (! $codes) {
            return [];
        }
        $found = Ticket::visibleTo($user)->where('customer_id', $ticket->customer_id)->whereIn('code', $codes)->get();
        if ($found->count() !== count(array_unique($codes))) {
            throw new BusinessException('Có mã không tồn tại hoặc không cùng khách với ticket này.');
        }

        return $found->all();
    }

    /** @return list<string> */
    private function emails(string $input): array
    {
        $emails = array_values(array_unique(array_filter(array_map(fn ($e) => strtolower(trim($e)), preg_split('/[\s,;]+/', $input)))));
        foreach ($emails as $email) {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new BusinessException("Địa chỉ $email không hợp lệ.");
            }
        }

        return $emails;
    }
}
