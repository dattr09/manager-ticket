<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Validation\Rule;

class SendBackToWork extends TicketAction
{
    public function label(): string
    {
        return 'Trả xử lý';
    }

    public function from(): array
    {
        return [TicketStatus::ReadyToReply];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.reply');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'reason' => ['required', 'string', 'max:5000'],
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer', Rule::exists('ticket_items', 'id')->where('ticket_id', $ticket->id)],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $sending = $ticket->messages()->wherePivot('purpose', 'result')->wherePivot('cycle_no', $ticket->cycle_no)->whereIn('state', ['queued', 'sending', 'unknown'])->exists();
        if ($sending) {
            $this->fail('Đang có thư kết quả chờ gửi hoặc chưa rõ kết quả. Hãy hủy hoặc đối chiếu thư đó trước.');
        }
        $ticket->items()->whereIn('id', $data['item_ids'])->where('status', '<>', 'withdrawn')->get()
            ->each(fn ($item) => $item->update(['status' => 'doing', 'revision' => $item->revision + 1]));
        $to = TicketStatus::InProgress;
        if (! $this->eligible($ticket->assignee, $ticket->team_id)) {
            $this->endAssignment($ticket, 'Người xử lý không còn quyền khi trả xử lý');
            $to = TicketStatus::New;
        }
        $this->move($ticket, $to, $actor, 'rework', "Trả xử lý: {$data['reason']}");
        $this->notifier->send([$ticket->assignee_id], 'rework', "{$ticket->code} cần xử lý thêm", $data['reason'], $ticket, null, null, $actor->id);

        return ['message' => 'Đã trả xử lý, các mục đã chọn cần kiểm lại.'];
    }
}
