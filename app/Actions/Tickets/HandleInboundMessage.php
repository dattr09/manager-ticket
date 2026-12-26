<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Validation\Rule;

class HandleInboundMessage extends TicketAction
{
    public bool $versioned = false;

    public function label(): string
    {
        return 'Đánh dấu thư đã xử lý';
    }

    public function from(): array
    {
        return TicketStatus::cases();
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.reply');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'message_id' => ['required', 'integer', Rule::exists('ticket_messages', 'message_id')->where('ticket_id', $ticket->id)],
            'outcome' => ['required', 'string', 'max:1000'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        TicketMessage::where('ticket_id', $ticket->id)->where('message_id', $data['message_id'])->whereNull('handled_at')->update(['handled_at' => now(), 'handled_by' => $actor->id]);
        $this->log($ticket, $actor, 'message_handled', "Đã xem thư khách: {$data['outcome']}");

        return ['message' => 'Đã đánh dấu thư đã xử lý.'];
    }
}
