<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Mail\OutboundMail;
use App\Services\Notifier;
use App\Services\Sla\SlaService;
use Illuminate\Validation\Rule;

class CancelTicket extends TicketAction
{
    public function __construct(SlaService $sla, Notifier $notifier, private readonly OutboundMail $mailer)
    {
        parent::__construct($sla, $notifier);
    }

    public function label(): string
    {
        return 'Hủy hoặc ghi trùng';
    }

    public function from(): array
    {
        return TicketStatus::working();
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.cancel');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'cancel_reason' => ['required', Rule::in(array_keys(config('ticketing.cancel_reasons')))],
            'evidence' => ['required', 'string', 'max:2000'],
            'duplicate_code' => ['nullable', 'required_if:cancel_reason,duplicate', 'string', 'max:24'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $message = 'Đã hủy ticket.';
        $main = null;
        if ($data['cancel_reason'] === 'duplicate') {
            $main = Ticket::visibleTo($actor)->where('code', trim($data['duplicate_code']))->first();
            if (! $main || $main->id === $ticket->id || $main->customer_id !== $ticket->customer_id || $main->status === TicketStatus::Cancelled) {
                $this->fail('Mã chính phải là ticket khác, cùng khách và chưa bị hủy.');
            }
            AddRelation::link($ticket, $main, 'duplicate_of', $actor);
            $this->log($main, $actor, 'duplicate_linked', "{$ticket->code} được ghi trùng với ticket này");
            $message = "Đã ghi trùng với {$main->code}.";
        }
        $inFlight = $ticket->messages()->where('direction', 'out')->whereIn('state', ['sending', 'unknown'])->exists();
        if ($inFlight) {
            $this->fail('Có thư đang gửi hoặc chưa rõ kết quả. Hãy đối chiếu thư đó trước khi hủy.');
        }
        $this->stopTimers($ticket);
        if ($waiting = $ticket->openWaiting()->first()) {
            $waiting->update(['ended_at' => now()->max($waiting->started_at), 'ended_by' => $actor->id, 'evidence' => 'Hủy ticket']);
        }
        $ticket->currentAssignment()->first()?->update(['ended_at' => now(), 'end_reason' => 'Hủy ticket']);
        $this->mailer->cancelPendingFor($ticket, 'Ticket đã hủy');
        $notify = [$ticket->assignee_id, $ticket->support_owner_id];
        $ticket->fill(['close_reason' => $data['cancel_reason'], 'closed_at' => now(), 'closed_by' => $actor->id, 'next_action' => null, 'next_action_at' => null]);
        $ticket->cycles()->where('cycle_no', $ticket->cycle_no)->update(['closed_at' => now(), 'closed_by' => $actor->id, 'close_reason' => $data['cancel_reason'], 'close_evidence' => $data['evidence']]);
        $this->move($ticket, TicketStatus::Cancelled, $actor, 'cancelled', label('cancel_reasons', $data['cancel_reason']).($main ? " {$main->code}" : '').": {$data['evidence']}", ['reason' => $data['cancel_reason'], 'main_code' => $main?->code]);
        $this->sla->cancel($ticket);
        $this->notifier->send($notify, 'cancelled', "{$ticket->code} đã hủy", $data['evidence'], $ticket, null, null, $actor->id);

        return ['message' => $message];
    }
}
