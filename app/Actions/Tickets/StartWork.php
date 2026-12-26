<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Validation\Rule;

class StartWork extends TicketAction
{
    public function label(): string
    {
        return 'Bắt đầu xử lý';
    }

    public function from(): array
    {
        return [TicketStatus::Accepted];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->id === $ticket->assignee_id;
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'start_timer' => ['boolean'],
            'work_kind' => ['nullable', Rule::in(array_keys(config('ticketing.work_kinds')))],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $ticket->currentAssignment()->firstOrFail()->update(['started_at' => now()]);
        $ticket->items()->where('status', 'todo')->whereDoesntHave('approvals', fn ($q) => $q->where('decision', 'pending'))->update(['status' => 'doing']);
        $this->move($ticket, TicketStatus::InProgress, $actor, 'started', "{$actor->name} bắt đầu xử lý");
        if (! empty($data['start_timer'])) {
            StartTimer::start($ticket, $actor, $data['work_kind'] ?? 'analysis');
        }

        return ['message' => 'Đã bắt đầu xử lý.'];
    }
}
