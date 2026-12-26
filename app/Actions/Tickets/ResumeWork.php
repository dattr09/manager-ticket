<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

class ResumeWork extends TicketAction
{
    public function label(): string
    {
        return 'Tiếp tục';
    }

    public function from(): array
    {
        return [TicketStatus::Waiting];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $this->isSupport($user, $ticket) || in_array($user->id, [$ticket->assignee_id, $ticket->reviewer_id], true);
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'evidence' => ['required', 'string', 'max:5000'],
            'next_action' => ['required', 'string', 'max:500'],
            'next_action_at' => ['required', 'date'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $waiting = $ticket->openWaiting()->firstOrFail();
        $waiting->update(['ended_at' => now()->max($waiting->started_at), 'ended_by' => $actor->id, 'evidence' => $data['evidence']]);
        $ticket->fill(['next_action' => $data['next_action'], 'next_action_at' => from_vn($data['next_action_at'])]);
        $to = TicketStatus::from($waiting->previous_status);
        $note = '';
        $needsPerson = $to !== TicketStatus::New;
        $person = $to === TicketStatus::Testing ? $ticket->reviewer : $ticket->assignee;
        $valid = $to === TicketStatus::Testing ? ($person?->is_active && $person->allows('tickets.test')) : $this->eligible($person, $ticket->team_id);
        if ($needsPerson && ! $valid) {
            $this->endAssignment($ticket, 'Người phụ trách không còn quyền khi tiếp tục');
            $ticket->reviewer_id = null;
            $ticket->items()->where('status', 'testing')->update(['status' => 'doing']);
            $to = TicketStatus::New;
            $note = '. Người cũ không còn quyền nên ticket quay về hàng chờ phân công';
        }
        $this->move($ticket, $to, $actor, 'resumed', 'Đã đủ điều kiện: '.$data['evidence'].$note);
        $this->sla->refreshTicket($ticket);
        $this->notifier->send([$ticket->support_owner_id, $ticket->assignee_id, $ticket->reviewer_id], 'resumed', "{$ticket->code} tiếp tục xử lý", $data['evidence'], $ticket, null, null, $actor->id);

        return ['message' => 'Đã tiếp tục ở bước “'.$to->label().'”'.$note.'.'];
    }
}
