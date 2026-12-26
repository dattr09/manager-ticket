<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Validation\Rule;

class WaiveRelation extends TicketAction
{
    public bool $versioned = false;

    public function label(): string
    {
        return 'Miễn trừ phụ thuộc';
    }

    public function from(): array
    {
        return [...TicketStatus::working(), TicketStatus::Resolved];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('approvals.decide');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'relation_id' => ['required', 'integer', Rule::exists('ticket_relations', 'id')->where('target_ticket_id', $ticket->id)->where('type', 'blocks')],
            'waived_reason' => ['required', 'string', 'max:1000'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $relation = $ticket->relationsIn()->with('source')->findOrFail($data['relation_id']);
        $relation->update(['waived_reason' => $data['waived_reason'], 'waived_by' => $actor->id]);
        $this->log($ticket, $actor, 'relation_waived', "Miễn trừ phụ thuộc {$relation->source->code}: {$data['waived_reason']}");

        return ['message' => 'Đã ghi quyết định miễn trừ.'];
    }
}
