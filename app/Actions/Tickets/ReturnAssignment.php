<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;

class ReturnAssignment extends TicketAction
{
    public function label(): string
    {
        return 'Trả lại';
    }

    public function from(): array
    {
        return [TicketStatus::Assigned, TicketStatus::Accepted];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->id === $ticket->assignee_id;
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'reason' => ['required', 'string', 'max:1000'],
            'suggested_team_id' => ['nullable', 'integer', 'exists:teams,id'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $leads = $this->notifier->leadIds($ticket);
        $suggested = Team::find($data['suggested_team_id'] ?? null)?->name;
        $this->stopTimers($ticket, $ticket->assignee_id);
        $this->endAssignment($ticket, 'Trả lại: '.$data['reason']);
        $summary = "{$actor->name} trả lại: {$data['reason']}".($suggested ? " (gợi ý nhóm $suggested)" : '');
        $this->move($ticket, TicketStatus::New, $actor, 'returned', $summary, ['suggested_team' => $suggested]);
        $this->notifier->send([$ticket->support_owner_id, ...$leads], 'returned', "{$ticket->code} bị trả lại", $summary, $ticket, null, null, $actor->id);

        return ['message' => 'Đã trả lại để Support phân công tiếp.'];
    }
}
