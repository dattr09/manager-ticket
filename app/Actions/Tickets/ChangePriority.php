<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Validation\Rule;

class ChangePriority extends TicketAction
{
    public function label(): string
    {
        return 'Đổi ưu tiên';
    }

    public function from(): array
    {
        return TicketStatus::working();
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.edit');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'impact' => ['required', Rule::in(array_keys(config('ticketing.impacts')))],
            'urgency' => ['required', Rule::in(array_keys(config('ticketing.urgencies')))],
            'priority' => ['required', Rule::in(array_keys(config('ticketing.priorities')))],
            'priority_reason' => ['required', 'string', 'max:500'],
            'is_urgent' => ['boolean'],
            'urgent_reason' => ['nullable', 'required_if_accepted:is_urgent', 'string', 'max:500'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $old = $ticket->priority;
        $urgent = ! empty($data['is_urgent']);
        $newlyUrgent = $urgent && ! $ticket->is_urgent;
        $ticket->fill(array_intersect_key($data, array_flip(['impact', 'urgency', 'priority', 'priority_reason'])));
        $ticket->fill($urgent
            ? ['is_urgent' => true, 'urgent_reason' => $data['urgent_reason']] + ($newlyUrgent ? ['urgent_by' => $actor->id, 'urgent_at' => now()] : [])
            : ['is_urgent' => false, 'urgent_reason' => null, 'urgent_by' => null, 'urgent_at' => null]);
        $ticket->save();
        $due = $old !== $ticket->priority ? $this->sla->changePriority($ticket) : [];
        $this->log($ticket, $actor, 'priority', ($old === $ticket->priority ? "Giữ {$old}" : "Đổi {$old} thành {$ticket->priority}").": {$data['priority_reason']}".($newlyUrgent ? ". Bật khẩn: {$data['urgent_reason']}" : ''), ['old' => $old, 'new' => $ticket->priority, 'due' => $due]);
        if ($newlyUrgent || ($ticket->priority === 'P1' && $old !== 'P1')) {
            $this->notifier->send([$ticket->assignee_id, $ticket->support_owner_id, ...$this->notifier->leadIds($ticket)], 'urgent', "[KHẨN] {$ticket->code} · {$ticket->subject}", $data['urgent_reason'] ?? $data['priority_reason'], $ticket, null, null, $actor->id);
        }

        return ['message' => 'Đã cập nhật ưu tiên.'];
    }
}
