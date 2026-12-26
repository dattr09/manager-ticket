<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Assignment;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Validation\Rule;

class ReopenTicket extends TicketAction
{
    public function label(): string
    {
        return 'Mở lại';
    }

    public function from(): array
    {
        return [TicketStatus::Resolved, TicketStatus::Closed];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.close');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'reason' => ['required', 'string', 'max:1000'],
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer', Rule::exists('ticket_items', 'id')->where('ticket_id', $ticket->id)],
            'keep_assignee' => ['boolean'],
            'next_action_at' => ['required', 'date'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $previous = $ticket->assignments()->latest('id')->first();
        $ticket->currentAssignment()->first()?->update(['ended_at' => now(), 'end_reason' => 'Mở vòng mới']);
        $ticket->fill([
            'cycle_no' => $ticket->cycle_no + 1, 'team_id' => null, 'assignee_id' => null, 'reviewer_id' => null,
            'resolved_at' => null, 'closed_at' => null, 'closed_by' => null, 'close_reason' => null, 'delivery_failed' => false,
            'next_action' => 'Phân công xử lý vòng mới', 'next_action_at' => from_vn($data['next_action_at']),
        ]);
        $ticket->cycles()->create(['cycle_no' => $ticket->cycle_no, 'open_reason' => $data['reason'], 'opened_at' => now(), 'opened_by' => $actor->id]);
        $ticket->items()->whereIn('id', $data['item_ids'])->get()->each(fn ($item) => $item->update(['status' => 'todo', 'revision' => $item->revision + 1]));

        $keep = ! empty($data['keep_assignee']) && $previous && $this->eligible($previous->assignee, $previous->team_id);
        $assignment = null;
        if ($keep) {
            $assignment = Assignment::create([
                'ticket_id' => $ticket->id, 'cycle_no' => $ticket->cycle_no, 'team_id' => $previous->team_id, 'assignee_id' => $previous->assignee_id,
                'assigned_by' => $actor->id, 'handover' => 'Mở lại: '.$data['reason'], 'assigned_at' => now(), 'accept_due_at' => now()->addMinutes(config('ticketing.reminders.accept_minutes')),
            ]);
            $ticket->fill(['team_id' => $previous->team_id, 'assignee_id' => $previous->assignee_id]);
        }
        $this->move($ticket, $keep ? TicketStatus::Assigned : TicketStatus::New, $actor, 'reopened', "Mở vòng {$ticket->cycle_no}: {$data['reason']}");
        $this->sla->open($ticket, now());
        if ($assignment) {
            $this->notifier->send([$assignment->assignee_id], 'assigned', "Việc mở lại cần nhận: {$ticket->code}", $data['reason'], $ticket, null, "assignment:{$assignment->id}");
        }

        return ['message' => "Đã mở vòng {$ticket->cycle_no}.".($keep ? '' : ' Ticket nằm trong hàng chờ phân công.')];
    }
}
