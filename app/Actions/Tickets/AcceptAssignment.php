<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

class AcceptAssignment extends TicketAction
{
    public function label(): string
    {
        return 'Nhận việc';
    }

    public function from(): array
    {
        return [TicketStatus::Assigned];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->id === $ticket->assignee_id && $user->allows('tickets.handle');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'assignment_id' => ['nullable', 'integer'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $assignment = $ticket->currentAssignment()->firstOrFail();
        if (! empty($data['assignment_id']) && (int) $data['assignment_id'] !== $assignment->id) {
            $this->conflict('Lượt giao này đã kết thúc. Hãy tải lại để xem lượt giao hiện tại.');
        }
        $assignment->update(['accepted_at' => now()]);
        $this->move($ticket, TicketStatus::Accepted, $actor, 'accepted', "{$actor->name} đã nhận việc", ['assignment_id' => $assignment->id]);
        $this->notifier->send([$ticket->support_owner_id], 'accepted', "{$actor->name} đã nhận {$ticket->code}", $ticket->subject, $ticket, null, null, $actor->id);

        return ['message' => 'Đã nhận việc.'];
    }
}
