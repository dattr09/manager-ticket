<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WaitingPeriod;
use Illuminate\Validation\Rule;

class PutOnHold extends TicketAction
{
    public function label(): string
    {
        return 'Đặt chờ';
    }

    public function from(): array
    {
        return [TicketStatus::New, TicketStatus::Accepted, TicketStatus::InProgress, TicketStatus::Testing];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $this->isSupport($user, $ticket) || $this->isStepOwner($user, $ticket);
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'reason' => ['required', Rule::in(array_keys(config('ticketing.waiting_reasons')))],
            'waiting_for' => ['required', 'string', 'max:255'],
            'request' => ['required', 'string', 'max:5000'],
            'external_ref' => ['nullable', 'string', 'max:255'],
            'remind_at' => ['required', 'date'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $remindAt = from_vn($data['remind_at']);
        if ($remindAt->isPast()) {
            $this->fail('Hẹn nhắc phải ở tương lai.');
        }
        $this->stopTimers($ticket);
        WaitingPeriod::create([
            'ticket_id' => $ticket->id,
            'cycle_no' => $ticket->cycle_no,
            'previous_status' => $ticket->status->value,
            'reason' => $data['reason'],
            'waiting_for' => $data['waiting_for'],
            'request' => $data['request'],
            'external_ref' => $data['external_ref'] ?? null,
            'started_at' => now(),
            'remind_at' => $remindAt,
            'created_by' => $actor->id,
        ]);
        $ticket->fill(['next_action' => "Kiểm tra phản hồi từ {$data['waiting_for']}", 'next_action_at' => $remindAt]);
        $this->move($ticket, TicketStatus::Waiting, $actor, 'waiting', label('waiting_reasons', $data['reason'])." · {$data['waiting_for']}: {$data['request']}", ['reason' => $data['reason'], 'remind_at' => vn($remindAt)]);
        $this->sla->refreshTicket($ticket);
        $this->notifier->send([$ticket->support_owner_id, $ticket->assignee_id], 'waiting', "{$ticket->code} chuyển sang chờ", $data['request'], $ticket, null, null, $actor->id);

        return ['message' => 'Đã đặt chờ và lên lịch nhắc.'];
    }
}
