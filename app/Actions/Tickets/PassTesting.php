<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

class PassTesting extends TicketAction
{
    public function label(): string
    {
        return 'Xác nhận đạt';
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
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $missing = CloseChecklist::unverifiedItems($ticket);
        if ($missing) {
            $this->fail('Chưa thể xác nhận đạt.', $missing);
        }
        $this->stopTimers($ticket, $actor->id);
        $ticket->fill(['next_action' => 'Gửi kết quả cho khách', 'next_action_at' => $ticket->next_action_at?->isFuture() ? $ticket->next_action_at : now()->addHour()]);
        $this->move($ticket, TicketStatus::ReadyToReply, $actor, 'test_passed', "{$actor->name} xác nhận đạt".(! empty($data['note']) ? ": {$data['note']}" : ''));
        $this->notifier->send([$ticket->support_owner_id], 'test_passed', "{$ticket->code} đã đạt, cần gửi kết quả", $ticket->subject, $ticket, null, null, $actor->id);

        return ['message' => 'Đã xác nhận đạt. Support sẽ phản hồi khách.'];
    }
}
