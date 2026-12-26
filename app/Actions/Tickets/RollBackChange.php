<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Validation\Rule;

class RollBackChange extends TicketAction
{
    public bool $versioned = false;

    public function label(): string
    {
        return 'Ghi hoàn tác';
    }

    public function from(): array
    {
        return [TicketStatus::InProgress, TicketStatus::Testing, TicketStatus::ReadyToReply, TicketStatus::Resolved];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->id === $ticket->assignee_id || $user->allows('tickets.assign');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'change_id' => ['required', 'integer', Rule::exists('change_records', 'id')->where('ticket_id', $ticket->id)],
            'rollback_result' => ['required', 'string', 'max:5000'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $change = $ticket->changes()->findOrFail($data['change_id']);
        if ($change->rolled_back_at) {
            $this->fail('Thay đổi này đã được hoàn tác.');
        }
        $change->update(['rolled_back_at' => now(), 'rollback_result' => $data['rollback_result']]);
        RecordChange::invalidateTests($ticket, $change->item_ids);
        $this->log($ticket, $actor, 'rolled_back', "Hoàn tác “{$change->summary}”: {$data['rollback_result']}");
        $this->notifier->send([$ticket->support_owner_id, $ticket->assignee_id, ...$this->notifier->leadIds($ticket)], 'rolled_back', "{$ticket->code}: đã hoàn tác thay đổi", $data['rollback_result'], $ticket, null, null, $actor->id);

        return ['message' => 'Đã ghi hoàn tác.'];
    }
}
