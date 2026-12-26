<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Validation\Rule;

class WithdrawItem extends TicketAction
{
    public function label(): string
    {
        return 'Rút hạng mục';
    }

    public function from(): array
    {
        return [TicketStatus::New, TicketStatus::Assigned, TicketStatus::Accepted, TicketStatus::InProgress, TicketStatus::Waiting, TicketStatus::Testing, TicketStatus::ReadyToReply, TicketStatus::Resolved];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('approvals.record');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'item_id' => ['required', 'integer', Rule::exists('ticket_items', 'id')->where('ticket_id', $ticket->id)],
            'approver_name' => ['required', 'string', 'max:255'],
            'evidence' => ['required', 'string', 'max:5000'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $item = $ticket->items()->findOrFail($data['item_id']);
        if ($item->status === 'withdrawn') {
            $this->fail('Mục này đã rút.');
        }
        if ($ticket->items()->where('status', '<>', 'withdrawn')->count() < 2) {
            $this->fail('Đây là mục cuối cùng. Nếu khách rút toàn bộ yêu cầu, hãy hủy ticket.');
        }
        $item->update(['status' => 'withdrawn']);
        $ticket->approvals()->create([
            'ticket_item_id' => $item->id, 'kind' => 'scope', 'title' => "Rút mục {$item->position}: {$item->title}", 'scope' => 'Không triển khai trong ticket này',
            'decision' => 'approved', 'decided_by_party' => 'customer', 'approver_name' => $data['approver_name'], 'decided_at' => now(), 'evidence' => $data['evidence'], 'created_by' => $actor->id, 'recorded_by' => $actor->id,
        ]);
        $this->log($ticket, $actor, 'item_withdrawn', "Rút mục {$item->position}, {$data['approver_name']} đồng ý: {$data['evidence']}");

        return ['message' => 'Đã rút hạng mục khỏi phạm vi.'];
    }
}
