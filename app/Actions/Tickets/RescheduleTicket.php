<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

class RescheduleTicket extends TicketAction
{
    public function label(): string
    {
        return 'Đặt hẹn';
    }

    public function from(): array
    {
        return [...TicketStatus::working(), TicketStatus::Resolved];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.edit') || $this->isStepOwner($user, $ticket);
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'next_action' => ['required', 'string', 'max:500'],
            'next_action_at' => ['required', 'date'],
            'requested_due_at' => ['nullable', 'date'],
            'committed_due_at' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $at = from_vn($data['next_action_at']);
        if ($at->isPast()) {
            $this->fail('Mốc tiếp theo phải ở tương lai.');
        }
        $old = ['next_action_at' => vn($ticket->next_action_at), 'requested_due_at' => vn($ticket->requested_due_at), 'committed_due_at' => vn($ticket->committed_due_at)];
        $ticket->fill(['next_action' => $data['next_action'], 'next_action_at' => $at]);
        // Hạn khách đề nghị và hạn đã thống nhất chỉ Support hoặc trưởng nhóm được đổi.
        if ($actor->allows('tickets.edit')) {
            $ticket->fill(['requested_due_at' => from_vn($data['requested_due_at'] ?? null), 'committed_due_at' => from_vn($data['committed_due_at'] ?? null)]);
        }
        if ($ticket->status === TicketStatus::Waiting) {
            $ticket->openWaiting()->first()?->update(['remind_at' => $at]);
        }
        $ticket->save();
        $this->log($ticket, $actor, 'scheduled', "{$data['next_action']} trước ".vn($at).". Lý do: {$data['reason']}", ['old' => $old]);

        return ['message' => 'Đã đặt hẹn mới.'];
    }
}
