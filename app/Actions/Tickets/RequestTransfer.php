<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;

class RequestTransfer extends TicketAction
{
    public bool $versioned = false;

    public function label(): string
    {
        return 'Đề nghị chuyển nhóm';
    }

    public function from(): array
    {
        return [TicketStatus::Accepted, TicketStatus::InProgress];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->id === $ticket->assignee_id;
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'reason' => ['required', 'string', 'max:2000'],
            'suggested_team_id' => ['nullable', 'integer', 'exists:teams,id'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $suggested = Team::find($data['suggested_team_id'] ?? null)?->name;
        $summary = 'Đề nghị chuyển'.($suggested ? " sang $suggested" : '').": {$data['reason']}";
        $this->log($ticket, $actor, 'transfer_requested', $summary);
        $this->notifier->send([$ticket->support_owner_id, ...$this->notifier->leadIds($ticket)], 'transfer_requested', "{$ticket->code}: đề nghị chuyển nhóm", $summary, $ticket, null, null, $actor->id);

        return ['message' => 'Đã gửi đề nghị tới Support và trưởng nhóm.'];
    }
}
