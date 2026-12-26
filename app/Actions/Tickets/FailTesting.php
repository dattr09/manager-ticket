<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

class FailTesting extends TicketAction
{
    public function label(): string
    {
        return 'Trả sửa';
    }

    public function from(): array
    {
        return [TicketStatus::Testing];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->id === $ticket->reviewer_id && $user->allows('tickets.test');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'reason' => ['required', 'string', 'max:5000'],
            'reproduce' => ['required', 'string', 'max:5000'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $this->stopTimers($ticket, $actor->id);
        $ticket->items()->whereIn('status', ['failed', 'testing'])->update(['status' => 'doing']);
        if (! $this->eligible($ticket->assignee, $ticket->team_id)) {
            $this->endAssignment($ticket, 'Người xử lý không còn quyền khi trả sửa');
            $this->move($ticket, TicketStatus::New, $actor, 'test_failed', "Chưa đạt: {$data['reason']}. Cần phân công lại.", ['reproduce' => $data['reproduce']]);
        } else {
            $this->move($ticket, TicketStatus::InProgress, $actor, 'test_failed', "Chưa đạt: {$data['reason']}", ['reproduce' => $data['reproduce']]);
        }
        $this->notifier->send([$ticket->assignee_id, $ticket->support_owner_id], 'test_failed', "{$ticket->code} kiểm thử chưa đạt", $data['reason'], $ticket, null, null, $actor->id);

        return ['message' => 'Đã trả về để sửa.'];
    }
}
