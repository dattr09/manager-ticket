<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketItem;
use App\Models\User;

class AddItem extends TicketAction
{
    public bool $versioned = false;

    public function label(): string
    {
        return 'Thêm hạng mục';
    }

    public function from(): array
    {
        return [TicketStatus::New, TicketStatus::Assigned, TicketStatus::Accepted, TicketStatus::InProgress, TicketStatus::Waiting, TicketStatus::Testing];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.edit');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'title' => ['required', 'string', 'max:500'],
            'source_no' => ['nullable', 'string', 'max:30'],
            'acceptance_criteria' => ['required', 'string', 'max:5000'],
            'is_required' => ['boolean'],
            'requires_approval' => ['boolean'],
            'estimate_hours' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $item = self::create($ticket, $data);
        $this->log($ticket, $actor, 'item', "Thêm mục {$item->position}: {$item->title}");

        return ['message' => 'Đã thêm hạng mục.'];
    }

    public static function create(Ticket $ticket, array $data): TicketItem
    {
        $working = in_array($ticket->status, [TicketStatus::InProgress, TicketStatus::Testing], true) && empty($data['requires_approval']);

        return $ticket->items()->create([
            'position' => (int) $ticket->items()->max('position') + 1,
            'source_no' => $data['source_no'] ?? null,
            'title' => $data['title'],
            'acceptance_criteria' => $data['acceptance_criteria'] ?? null,
            'is_required' => $data['is_required'] ?? true,
            'requires_approval' => $data['requires_approval'] ?? false,
            'estimate_seconds' => isset($data['estimate_hours']) ? (int) round($data['estimate_hours'] * 3600) : null,
            'status' => $working ? 'doing' : 'todo',
        ]);
    }
}
