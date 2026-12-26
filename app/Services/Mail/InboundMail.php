<?php

namespace App\Services\Mail;

use App\Actions\Tickets\TicketAction;
use App\Exceptions\BusinessException;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Website;
use App\Services\AttachmentStore;
use App\Services\Notifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Ghi nhận thư đến nhập tay, tìm trùng, gợi ý và gắn vào ticket. */
class InboundMail
{
    /** Các loại thư không cần Support xem lại sau khi đã phân loại. */
    private const NO_ACTION = ['original', 'thanks', 'auto', 'confirmation'];

    public function __construct(private readonly AttachmentStore $files, private readonly OutboundMail $outbound, private readonly Notifier $notifier) {}

    /** Ghi thư. Trùng Message-ID thì trả về thư đã có, giống nội dung thì đánh dấu nghi trùng. */
    public function record(User $actor, array $data): Message
    {
        $messageId = $this->cleanId($data['message_id'] ?? null);
        if ($messageId && ($existing = Message::where('direction', 'in')->where('message_id', $messageId)->where('mailbox_id', $data['mailbox_id'])->first())) {
            return $existing;
        }
        $body = $this->toText($data['body']);
        $fingerprint = hash('sha256', implode('|', [strtolower($data['from_email']), $this->baseSubject($data['subject']), preg_replace('/\s+/u', ' ', mb_strtolower($body))]));
        $twin = Message::where('direction', 'in')->where('fingerprint', $fingerprint)->oldest('id')->first();
        $website = $data['website_id'] ?? null;
        $review = blank($website) || $twin;

        $message = Message::create([
            'mailbox_id' => $data['mailbox_id'],
            'direction' => 'in',
            'kind' => 'inbound',
            'state' => $review ? 'needs_review' : 'unprocessed',
            'message_id' => $messageId,
            'in_reply_to' => $this->cleanId($data['in_reply_to'] ?? null),
            'references' => $data['references'] ?? null,
            'fingerprint' => $fingerprint,
            'duplicate_of_id' => $twin?->id,
            'from_name' => $data['from_name'] ?? null,
            'from_email' => strtolower($data['from_email']),
            'forwarded_by' => $data['forwarded_by'] ?? null,
            'subject' => $data['subject'],
            'body' => $body,
            'source_link' => $data['source_link'] ?? null,
            'is_auto' => $data['is_auto'] ?? $this->looksAutomatic($data['from_email'], $data['subject']),
            'website_id' => $website,
            'customer_id' => $website ? Website::findOrFail($website)->customer_id : null,
            'holder_id' => $data['holder_id'] ?? $actor->id,
            'remind_at' => from_vn($data['remind_at'] ?? null) ?? now()->addHours(2),
            'review_note' => $twin ? "Nghi trùng với thư #{$twin->id}" : ($website ? null : 'Chưa xác định website'),
            'received_at' => from_vn($data['received_at']),
            'created_by' => $actor->id,
        ]);
        foreach ($data['files'] ?? [] as $file) {
            $this->files->store($file, $actor, ['message_id' => $message->id]);
        }

        return $message;
    }

    /** Thư trong phạm vi: khách được cấp, thư mình giữ hoặc thư chưa rõ khách mà mình nhập. */
    public function visibleTo(User $user): Builder
    {
        $query = Message::query();
        if (! $user->allows('inbox.manage')) {
            return $query->whereRaw('1 = 0');
        }
        $ids = $user->customerIds();

        return $ids === null ? $query : $query->where(fn ($q) => $q
            ->whereIn('messages.customer_id', $ids)
            ->orWhere(fn ($w) => $w->whereNull('messages.customer_id')->where(fn ($x) => $x->where('messages.holder_id', $user->id)->orWhere('messages.created_by', $user->id)))
            ->orWhereHas('tickets', fn ($t) => $t->visibleTo($user)));
    }

    /** Gợi ý ticket theo luồng thư, mã trong tiêu đề, website và liên hệ. @return Collection<int, array{ticket: Ticket, reasons: list<string>, score: int}> */
    public function suggest(Message $message, User $user): Collection
    {
        $scores = [];
        $add = function (iterable $ids, int $score, string $reason) use (&$scores) {
            foreach ($ids as $id) {
                $scores[$id]['score'] = ($scores[$id]['score'] ?? 0) + $score;
                $scores[$id]['reasons'][] = $reason;
            }
        };
        $thread = array_values(array_unique(array_filter([$message->in_reply_to, ...array_map($this->cleanId(...), preg_split('/[\s,]+/', (string) $message->references))])));
        if ($thread) {
            $add(DB::table('ticket_messages')->join('messages', 'messages.id', '=', 'ticket_messages.message_id')->whereIn('messages.message_id', $thread)->distinct()->pluck('ticket_id'), 100, 'Cùng luồng thư');
        }
        if (preg_match_all('/\b'.preg_quote(config('ticketing.code_prefix'), '/').'-\d{6}-\d{6}\b/', $message->subject, $codes)) {
            $add(Ticket::whereIn('code', array_unique($codes[0]))->pluck('id'), 50, 'Có mã trong tiêu đề');
        }
        $recent = fn () => Ticket::query()->where(fn ($q) => $q->open()->orWhere('closed_at', '>', now()->subDays(60)))->latest('id')->limit(10);
        if ($message->website_id) {
            $add($recent()->where('website_id', $message->website_id)->pluck('id'), 20, 'Cùng website');
        }
        $add($recent()->where('sender_email', $message->from_email)->pluck('id'), 15, 'Cùng người gửi');

        return Ticket::visibleTo($user)->with(['website.domains', 'assignee'])->whereIn('id', array_keys($scores))->get()
            ->map(fn ($t) => ['ticket' => $t, 'reasons' => $scores[$t->id]['reasons'], 'score' => $scores[$t->id]['score']])
            ->sortByDesc('score')->take(8)->values();
    }

    /** @return list<Contact> Liên hệ khớp người gửi, để gợi ý website mà không tự gán. */
    public function contactsFor(Message $message, User $user): Collection
    {
        $ids = $user->customerIds();

        return Contact::with('customer.websites.domains')->where('email', $message->from_email)->where('is_active', true)
            ->when($ids !== null, fn ($q) => $q->whereIn('customer_id', $ids))->get();
    }

    /** Gắn thư vào ticket đã khóa. Không tự tiếp tục, không tự mở lại. */
    public function link(Message $message, Ticket $ticket, string $purpose, User $actor, bool $senderConfirmed = false): void
    {
        $message = Message::whereKey($message->id)->lockForUpdate()->first();
        if ($message->direction !== 'in') {
            throw new BusinessException('Chỉ gắn thư đến.');
        }
        if (($message->customer_id && $message->customer_id !== $ticket->customer_id)
            || $message->tickets()->where('tickets.customer_id', '<>', $ticket->customer_id)->exists()) {
            throw new BusinessException('Thư này thuộc khách khác. Hãy tách nội dung thành thư riêng cho từng khách.');
        }
        $known = Contact::where('customer_id', $ticket->customer_id)->where('email', $message->from_email)->whereNotNull('verified_at')->exists()
            || $ticket->sender_email === $message->from_email;
        if (! $known && ! $senderConfirmed) {
            throw new BusinessException("Người gửi {$message->from_email} chưa có trong danh bạ đã xác minh của {$ticket->customer->name}. Hãy đánh dấu đã xác minh người gửi nếu bạn chắc chắn.");
        }
        $handled = in_array($purpose, self::NO_ACTION, true);
        $this->outbound->attach($ticket, $message, $purpose, $handled);
        $message->update(['state' => 'linked', 'customer_id' => $ticket->customer_id, 'website_id' => $message->website_id ?? $ticket->website_id, 'remind_at' => null]);
        // Tệp của thư đi theo ticket, vẫn ở phạm vi nội bộ cho tới khi Support duyệt gửi.
        $message->ownFiles()->whereNull('ticket_id')->update(['ticket_id' => $ticket->id]);
        TicketAction::event($ticket, $actor, 'mail_received', label('inbound_purposes', $purpose).": {$message->subject}", ['message_id' => $message->id, 'purpose' => $purpose, 'sender_confirmed' => ! $known]);
        if (! $handled) {
            $this->notifier->send([$ticket->support_owner_id, $ticket->assignee_id], 'customer_replied', "{$ticket->code}: ".($purpose === 'partner' ? 'đối tác' : 'khách').' vừa trả lời', Str::limit($message->body, 200), $ticket, null, "inbound:{$message->id}:{$ticket->id}", $actor->id);
        }
    }

    public function cleanId(?string $id): ?string
    {
        $id = trim((string) $id, " \t\n\r<>");

        return $id === '' ? null : mb_substr($id, 0, 250);
    }

    /** Thư HTML được đổi sang văn bản: không giữ thẻ, mã hay ảnh từ xa. */
    private function toText(string $body): string
    {
        if (preg_match('/<(html|body|div|p|br|table|span|script|img|a)\b[^>]*>/i', $body)) {
            $body = preg_replace('#<(script|style|head)\b.*?(</\1>|\z)#is', '', $body);
            $body = preg_replace(['#<br\s*/?>#i', '#</(p|div|tr|li|h[1-6])>#i'], "\n", $body);
            $body = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return trim(preg_replace("/\n{3,}/", "\n\n", str_replace(["\r\n", "\r"], "\n", $body)));
    }

    private function baseSubject(string $subject): string
    {
        return mb_strtolower(trim(preg_replace('/^\s*((re|fw|fwd|tl|ct)\s*:\s*)+/iu', '', $subject)));
    }

    private function looksAutomatic(string $from, string $subject): bool
    {
        return (bool) (preg_match('/^(mailer-daemon|postmaster|no-?reply|do-?not-?reply)@/i', $from)
            || preg_match('/(out of office|automatic reply|auto[- ]?reply|trả lời tự động|undeliver|delivery status notification|mail delivery failed)/iu', $subject));
    }
}
