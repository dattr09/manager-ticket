<?php

namespace App\Services\Mail;

use App\Actions\Tickets\CloseChecklist;
use App\Actions\Tickets\TicketAction;
use App\Enums\TicketStatus;
use App\Exceptions\BusinessException;
use App\Jobs\DeliverMail;
use App\Models\Assignment;
use App\Models\Contact;
use App\Models\Message;
use App\Models\OutboxEntry;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Notifier;
use App\Services\Sla\SlaService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Soạn và xếp thư gửi đi. Nguyên tắc: lưu thành công trước, gửi sau.
 * Mọi hàm ghi ở đây phải được gọi trong giao dịch đã khóa ticket.
 */
class OutboundMail
{
    /** Thư khách có nội dung, được tính là phản hồi đầu tiên. */
    private const CUSTOMER_KINDS = ['ack', 'info_request', 'migration', 'progress', 'quote', 'result', 'other'];

    public function __construct(private readonly TemplateRenderer $templates, private readonly SlaService $sla, private readonly Notifier $notifier) {}

    public static function isCustomerKind(string $kind): bool
    {
        return in_array($kind, self::CUSTOMER_KINDS, true);
    }

    // ---- Thư giao việc nội bộ ----

    public function queueAssignmentMail(Ticket $ticket, Assignment $assignment, User $actor): Message
    {
        $criteria = $ticket->items()->where('status', '<>', 'withdrawn')->get()->map(fn ($i) => $i->acceptance_criteria ?: $i->title)->join('; ');
        $variables = [
            'nguoi_nhan' => $assignment->assignee->name,
            'ticket_code' => $ticket->code,
            'domain' => $ticket->website->domain,
            'priority' => $ticket->priority.($ticket->is_urgent ? ' · KHẨN: '.$ticket->urgent_reason : ''),
            'tom_tat_noi_bo' => $assignment->handover ?: $ticket->subject,
            'tieu_chi_dat' => Str::limit($criteria, 500) ?: 'theo mô tả trong ticket',
            'han_nhan' => vn($assignment->accept_due_at),
            'hen_cap_nhat' => vn($ticket->next_action_at, empty: 'chưa đặt'),
            'lien_ket_noi_bo' => route('tickets.show', ['ticket' => $ticket, 'assignment' => $assignment->id]),
            'support_owner' => $ticket->supportOwner->name,
        ];
        $body = $this->templates->render($this->templates->template('M07')?->body ?? "Bạn được giao {{ticket_code}} — {{domain}}.\n\n{{tom_tat_noi_bo}}\n\nMở {{lien_ket_noi_bo}} để nhận việc.", $variables);
        $message = Message::create([
            'direction' => 'out', 'kind' => 'assignment', 'state' => 'queued', 'message_id' => $this->newMessageId(),
            'to' => [$assignment->assignee->email], 'cc' => [], 'subject' => TemplateRenderer::subject($ticket), 'body' => $body,
            'customer_id' => $ticket->customer_id, 'website_id' => $ticket->website_id, 'created_by' => $actor->id,
        ]);
        $this->attach($ticket, $message, 'assignment');
        $this->enqueue($message, "assignment:{$assignment->id}", $assignment->id);

        return $message;
    }

    // ---- Thư khách và đối tác ----

    /** Kiểm tra trước khi gửi. @return array{errors: list<string>, warnings: list<string>} */
    public function review(Ticket $ticket, Message $draft): array
    {
        $errors = $warnings = [];
        $recipients = $this->recipients($draft);
        if (! $draft->to) {
            $errors[] = 'Chưa có người nhận.';
        }
        if ($missing = TemplateRenderer::unfilled($draft->subject."\n".$draft->body)) {
            $errors[] = 'Còn biến chưa điền: '.implode(', ', $missing).'.';
        }
        if ($internal = User::whereIn('email', $recipients)->pluck('email')->all()) {
            $errors[] = 'Có địa chỉ nội bộ trong người nhận: '.implode(', ', $internal).'.';
        }
        $partner = $draft->kind === 'partner';
        $known = Contact::where('customer_id', $ticket->customer_id)->where('is_active', true)->whereIn('email', $recipients)->get()->keyBy(fn ($c) => strtolower($c->email));
        $foreign = Contact::where('customer_id', '<>', $ticket->customer_id)->where('is_partner', false)->whereIn('email', $recipients)->pluck('email')->map('strtolower')->reject(fn ($e) => $known->has($e));
        foreach ($recipients as $email) {
            $contact = $known->get($email);
            if ($foreign->contains($email)) {
                $warnings[] = "$email là liên hệ của khách khác, không thuộc {$ticket->customer->name}.";
            } elseif (! $contact) {
                $warnings[] = "$email chưa có trong danh bạ của {$ticket->customer->name}.";
            } elseif (! $contact->verified_at) {
                $warnings[] = "$email chưa được xác minh.";
            } elseif ($contact->is_partner !== $partner) {
                $warnings[] = $partner ? "$email là liên hệ của khách, không phải đối tác." : "$email là đối tác, không phải khách.";
            }
        }
        $attachments = $draft->attachments()->get();
        foreach ($attachments as $file) {
            if ($file->scan_state !== 'clean') {
                $errors[] = "Tệp {$file->original_name} chưa kiểm tra xong hoặc bị chặn.";
            } elseif ($file->scope !== ($partner ? 'partner' : 'customer') || $file->ticket_id !== $ticket->id) {
                $errors[] = "Tệp {$file->original_name} chưa được duyệt để gửi ".($partner ? 'đối tác' : 'khách').'.';
            }
        }
        if ($attachments->sum('size') > config('ticketing.mail.max_total_attachment_bytes')) {
            $errors[] = 'Tổng dung lượng tệp vượt 20 MB.';
        }
        if ($draft->kind === 'result') {
            $errors = [...$errors, ...$this->resultBlockers($ticket, $draft)];
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    /** @return list<string> */
    public function resultBlockers(Ticket $ticket, ?Message $draft = null): array
    {
        $errors = [];
        if ($ticket->status !== TicketStatus::ReadyToReply) {
            $errors[] = "{$ticket->code} đang ở bước “{$ticket->status->label()}”, chưa thể gửi thư kết quả.";
        }
        foreach (CloseChecklist::unverifiedItems($ticket) as $problem) {
            $errors[] = "{$ticket->code}: $problem.";
        }
        $other = $ticket->messages()->wherePivot('purpose', 'result')->wherePivot('cycle_no', $ticket->cycle_no)->whereIn('state', ['queued', 'sending', 'unknown'])
            ->when($draft, fn ($q) => $q->where('messages.id', '<>', $draft->id))->exists();
        if ($other) {
            $errors[] = "{$ticket->code} đã có một thư kết quả đang chờ gửi hoặc chưa rõ kết quả.";
        }

        return $errors;
    }

    /** @param Collection<int, Ticket> $tickets Các mã cùng nhận thư này, đã khóa. */
    public function queue(Collection $tickets, Message $draft, User $actor): void
    {
        $this->claimDraft($draft);
        $draft->update(['state' => 'queued', 'guard' => $this->guard($tickets, $draft)]);
        foreach ($tickets as $ticket) {
            TicketAction::event($ticket, $actor, 'mail_queued', 'Xếp gửi '.mb_strtolower(label('outbound_kinds', $draft->kind)).' tới '.implode(', ', $this->recipients($draft)), ['message_id' => $draft->id]);
        }
        $this->enqueue($draft, "message:{$draft->id}");
    }

    /** Support đã trả lời từ hộp thư có sẵn: ghi nhận bằng chứng, không phát lại. */
    public function recordExternal(Collection $tickets, Message $draft, User $actor, CarbonInterface $sentAt, string $evidence): void
    {
        foreach ($tickets as $ticket) {
            if ($sentAt->isFuture() || $sentAt->lt($ticket->received_at)) {
                throw new BusinessException("Giờ gửi phải sau giờ nhận yêu cầu {$ticket->code} và không ở tương lai.");
            }
        }
        $this->claimDraft($draft);
        $draft->update(['state' => 'sent', 'sent_at' => $sentAt, 'sent_externally' => true, 'delivery_evidence' => $evidence, 'guard' => $this->guard($tickets, $draft)]);
        $this->applySent($draft, $sentAt, $actor);
    }

    /** Tác động sau khi thư được chấp nhận: phản hồi đầu, SLA và chuyển bước với thư kết quả. */
    public function applySent(Message $message, CarbonInterface $sentAt, ?User $actor = null): void
    {
        $kindLabel = $message->kind === 'assignment' ? 'thư giao việc' : mb_strtolower(label('outbound_kinds', $message->kind));
        foreach ($message->ticketLinks()->orderBy('ticket_id')->get() as $link) {
            $ticket = Ticket::whereKey($link->ticket_id)->lockForUpdate()->first();
            TicketAction::event($ticket, $actor, 'mail_sent', 'Đã gửi '.$kindLabel.' tới '.implode(', ', $this->recipients($message)).($message->sent_externally ? ' (ghi nhận từ hộp thư)' : ''), ['message_id' => $message->id]);
            if (! self::isCustomerKind($message->kind)) {
                continue;
            }
            if (! $ticket->first_response_at || $sentAt->lt($ticket->first_response_at)) {
                $ticket->first_response_at = $sentAt;
                $ticket->save();
                $first = $ticket->slaTargets()->where('type', 'first_response')->where('state', '<>', 'cancelled')->whereNull('met_at')->exists();
                if ($first && $ticket->cycle_no === 1) {
                    $this->sla->meet($ticket, 'first_response', $sentAt);
                }
            }
            if ($message->kind === 'quote') {
                $this->sla->meet($ticket, 'eta', $sentAt);
            }
            if ($message->kind === 'result') {
                $this->applyResult($ticket, $message, $link, $sentAt, $actor);
            }
        }
    }

    private function applyResult(Ticket $ticket, Message $message, TicketMessage $link, CarbonInterface $sentAt, ?User $actor): void
    {
        $guard = $message->guard[$ticket->id] ?? null;
        if ($ticket->status !== TicketStatus::ReadyToReply || $guard !== $this->fingerprint($ticket) || $link->cycle_no !== $ticket->cycle_no) {
            // Thư đã đi thật nhưng hồ sơ đã đổi: giữ bằng chứng, để người quyết định.
            TicketAction::event($ticket, $actor, 'mail_mismatch', 'Thư kết quả đã gửi nhưng ticket thay đổi trong lúc gửi. Support cần đối chiếu.', ['message_id' => $message->id]);
            $this->notifier->send([$ticket->support_owner_id], 'mail_mismatch', "{$ticket->code}: cần đối chiếu thư kết quả", 'Ticket đã thay đổi trong lúc gửi thư.', $ticket);

            return;
        }
        $ticket->fill(['resolved_at' => $sentAt, 'delivery_failed' => false, 'next_action' => 'Chờ khách xác nhận, nhắc lại nếu chưa có phản hồi', 'next_action_at' => now()->addDays(2), 'status' => TicketStatus::Resolved]);
        $ticket->version++;
        $ticket->save();
        $ticket->cycles()->where('cycle_no', $ticket->cycle_no)->update(['resolved_at' => $sentAt]);
        $this->sla->meet($ticket, 'resolution', $sentAt);
        TicketAction::event($ticket, $actor, 'resolved', 'Thư kết quả đã được chấp nhận, chờ khách xác nhận', ['message_id' => $message->id], TicketStatus::ReadyToReply);
        $this->notifier->send([$ticket->support_owner_id, $ticket->assignee_id], 'resolved', "{$ticket->code} đã gửi kết quả", $ticket->subject, $ticket, null, "resolved:{$message->id}");
    }

    /** Thư bị trả lại. Thư kết quả bị trả ở bước chờ xác nhận đưa ticket về chờ Support phản hồi. */
    public function markBounced(Message $message, string $evidence, ?User $actor): void
    {
        if ($message->direction !== 'out' || ! in_array($message->state, ['sent', 'unknown'], true)) {
            throw BusinessException::conflict('Chỉ đánh dấu trả lại với thư đã gửi hoặc chưa rõ kết quả.');
        }
        $message->update(['state' => 'bounced', 'last_error' => mb_substr($evidence, 0, 1000)]);
        foreach ($message->ticketLinks()->orderBy('ticket_id')->get() as $link) {
            $ticket = Ticket::whereKey($link->ticket_id)->lockForUpdate()->first();
            TicketAction::event($ticket, $actor, 'mail_bounced', "Thư bị trả lại: $evidence", ['message_id' => $message->id]);
            if ($message->kind === 'result' && $link->cycle_no === $ticket->cycle_no) {
                $ticket->delivery_failed = true;
                if ($ticket->status === TicketStatus::Resolved) {
                    $ticket->fill(['status' => TicketStatus::ReadyToReply, 'resolved_at' => null, 'next_action' => 'Gửi lại thư kết quả', 'next_action_at' => now()->addHour()]);
                    $ticket->version++;
                    $ticket->cycles()->where('cycle_no', $ticket->cycle_no)->update(['resolved_at' => null]);
                    TicketAction::event($ticket, $actor, 'result_bounced', 'Khách chưa nhận được kết quả, quay về chờ Support phản hồi', [], TicketStatus::Resolved);
                }
                $ticket->save();
                if ($ticket->status === TicketStatus::ReadyToReply) {
                    $this->sla->unmeet($ticket, 'resolution');
                }
            }
            $this->notifier->send([$ticket->support_owner_id], 'mail_bounced', "{$ticket->code}: thư bị trả lại", $evidence, $ticket, null, "bounced:{$message->id}");
        }
    }

    /** Gửi lại thư lỗi. Thư chưa rõ kết quả chỉ gửi lại sau khi người đối chiếu xác nhận chưa đi. */
    public function retry(Message $message, User $actor, ?string $checked = null): void
    {
        if ($message->state === 'unknown' && blank($checked)) {
            throw new BusinessException('Thư chưa rõ kết quả. Hãy đối chiếu hộp thư đã gửi và ghi kết quả đối chiếu trước khi gửi lại.');
        }
        if (! in_array($message->state, ['failed', 'unknown'], true)) {
            throw BusinessException::conflict('Thư này không ở trạng thái có thể gửi lại.');
        }
        $entry = OutboxEntry::where('message_id', $message->id)->latest('id')->lockForUpdate()->firstOrFail();
        $entry->update(['state' => 'pending', 'attempts' => 0, 'available_at' => now(), 'locked_at' => null]);
        $message->update(['state' => 'queued', 'last_error' => null]);
        foreach ($message->tickets as $ticket) {
            TicketAction::event($ticket, $actor, 'mail_retry', 'Gửi lại thư'.($checked ? ". Đã đối chiếu: $checked" : ''), ['message_id' => $message->id]);
        }
        DeliverMail::dispatch($entry->id)->afterCommit();
    }

    /** Đối chiếu thấy thư chưa rõ kết quả thực ra đã đi. */
    public function confirmSent(Message $message, User $actor, CarbonInterface $sentAt, string $evidence): void
    {
        if (! in_array($message->state, ['unknown', 'failed'], true)) {
            throw BusinessException::conflict('Thư này không cần đối chiếu.');
        }
        if ($sentAt->isFuture() || $sentAt->lt($message->created_at->subMinute())) {
            throw new BusinessException('Giờ gửi không hợp lệ.');
        }
        OutboxEntry::where('message_id', $message->id)->whereIn('state', ['unknown', 'failed', 'pending'])->update(['state' => 'done']);
        $message->update(['state' => 'sent', 'sent_at' => $sentAt, 'delivery_evidence' => $evidence]);
        $this->applySent($message, $sentAt, $actor);
    }

    public function cancel(Message $message, string $reason, ?User $actor = null): void
    {
        if (! in_array($message->state, ['draft', 'queued', 'failed'], true)) {
            throw BusinessException::conflict('Thư đang gửi hoặc đã gửi, không hủy được.');
        }
        OutboxEntry::where('message_id', $message->id)->whereIn('state', ['pending', 'failed'])->update(['state' => 'cancelled', 'last_error' => $reason]);
        $message->update(['state' => 'cancelled', 'last_error' => $reason]);
        foreach ($message->tickets as $ticket) {
            TicketAction::event($ticket, $actor, 'mail_cancelled', "Hủy thư: $reason", ['message_id' => $message->id]);
        }
    }

    public function cancelPendingFor(Ticket $ticket, string $reason): void
    {
        $ticket->messages()->where('direction', 'out')->whereIn('state', ['draft', 'queued', 'failed'])->get()
            ->filter(fn (Message $m) => $m->tickets()->count() === 1)
            ->each(fn (Message $m) => $this->cancel($m, $reason));
    }

    /** Lý do không nên phát thư đã xếp hàng nữa, null là còn hợp lệ. */
    public function staleReason(Message $message, ?Assignment $assignment): ?string
    {
        if ($assignment) {
            return $assignment->ended_at ? 'Lượt giao đã kết thúc trước khi gửi' : ($assignment->assignee->is_active ? null : 'Người nhận đã bị khóa');
        }
        if ($message->attachments()->where('scan_state', '<>', 'clean')->exists()) {
            return 'Có tệp không còn được phép gửi';
        }
        if ($message->kind !== 'result') {
            return null;
        }
        foreach ($message->tickets as $ticket) {
            if ($ticket->status !== TicketStatus::ReadyToReply || ($message->guard[$ticket->id] ?? null) !== $this->fingerprint($ticket)) {
                return "{$ticket->code} đã thay đổi sau khi duyệt thư kết quả";
            }
        }

        return null;
    }

    public function attach(Ticket $ticket, Message $message, string $purpose, bool $handled = true): TicketMessage
    {
        return TicketMessage::firstOrCreate(
            ['ticket_id' => $ticket->id, 'message_id' => $message->id, 'cycle_no' => $ticket->cycle_no, 'purpose' => $purpose],
            ['handled_at' => $handled ? now() : null],
        );
    }

    public function newMessageId(): string
    {
        $host = parse_url(config('app.url'), PHP_URL_HOST) ?: 'localhost';

        return strtolower((string) Str::ulid()).'@'.$host;
    }

    /** @return list<string> */
    public function recipients(Message $message): array
    {
        return array_values(array_unique(array_map('strtolower', [...($message->to ?? []), ...($message->cc ?? [])])));
    }

    private function claimDraft(Message $draft): void
    {
        $locked = Message::whereKey($draft->id)->lockForUpdate()->first();
        if ($locked->state !== 'draft') {
            throw BusinessException::conflict('Thư này đã được gửi hoặc đang chờ gửi.');
        }
    }

    private function guard(Collection $tickets, Message $draft): ?array
    {
        return $draft->kind === 'result' ? $tickets->mapWithKeys(fn (Ticket $t) => [$t->id => $this->fingerprint($t)])->all() : null;
    }

    /** Dấu vết vòng và bản sửa đã kiểm. Đổi một trong hai thì thư kết quả đã duyệt không còn đúng. */
    private function fingerprint(Ticket $ticket): string
    {
        return $ticket->cycle_no.'|'.$ticket->items()->get()->map(fn ($i) => "{$i->id}:{$i->revision}:{$i->status}")->join(',');
    }

    private function enqueue(Message $message, string $key, ?int $assignmentId = null): void
    {
        $entry = OutboxEntry::create(['event_key' => $key, 'message_id' => $message->id, 'assignment_id' => $assignmentId, 'available_at' => now()]);
        DeliverMail::dispatch($entry->id)->afterCommit();
    }
}
