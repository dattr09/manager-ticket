<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

class HandOverSupport extends TicketAction
{
    public function label(): string
    {
        return 'Đổi đầu mối Support';
    }

    public function from(): array
    {
        return [...TicketStatus::working(), TicketStatus::Resolved];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.assign');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'support_owner_id' => ['required', 'integer', 'exists:users,id'],
            'reason' => ['required', 'string', 'max:500'],
            'confirmed' => ['accepted'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $new = User::find($data['support_owner_id']);
        if (! $new->is_active || ! $new->allows('tickets.reply') || ! $new->canSeeCustomer($ticket->customer_id)) {
            $this->fail('Đầu mối mới phải là Support đang hoạt động và được cấp quyền trên khách này.');
        }
        $old = $ticket->supportOwner;
        $ticket->support_owner_id = $new->id;
        $ticket->save();
        $this->log($ticket, $actor, 'support_owner', "Đổi đầu mối Support từ {$old->name} sang {$new->name}: {$data['reason']}", ['old' => $old->id, 'new' => $new->id]);
        $this->notifier->send([$old->id, $new->id], 'support_owner', "{$ticket->code}: đầu mối Support là {$new->name}", $data['reason'], $ticket, null, null, $actor->id);

        return ['message' => "Đầu mối Support là {$new->name}."];
    }
}
