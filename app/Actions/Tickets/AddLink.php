<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Rules\SafeUrl;
use Illuminate\Validation\Rule;

class AddLink extends TicketAction
{
    public bool $versioned = false;

    public function label(): string
    {
        return 'Thêm liên kết';
    }

    public function from(): array
    {
        return TicketStatus::cases();
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.note');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'label' => ['required', 'string', 'max:120'],
            'url' => ['required', 'string', 'max:1000', new SafeUrl],
            'scope' => ['required', Rule::in(['internal', 'customer'])],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $ticket->links()->create(['label' => $data['label'], 'url' => $data['url'], 'scope' => $data['scope'], 'created_by' => $actor->id]);
        $this->log($ticket, $actor, 'link', "Thêm liên kết {$data['label']}");

        return ['message' => 'Đã thêm liên kết.'];
    }
}
