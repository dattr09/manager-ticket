<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Validation\Rule;

class CloseTicket extends TicketAction
{
    public function label(): string
    {
        return 'Đóng ticket';
    }

    public function from(): array
    {
        return [TicketStatus::Resolved];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.close');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'resolution_summary' => ['required', 'string', 'max:10000'],
            'root_cause' => ['nullable', 'string', 'max:5000'],
            'close_reason' => ['required', Rule::in(array_keys(config('ticketing.close_reasons')))],
            'close_evidence' => ['required', 'string', 'max:5000'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $missing = collect(CloseChecklist::for($ticket))->reject->ok->pluck('label')->all();
        if ($data['close_reason'] === 'approved_exception' && ! $ticket->approvals()->where('kind', 'closing')->where('decision', 'approved')->exists()) {
            $missing[] = 'Đóng không có xác nhận của khách cần phiếu duyệt “Đóng không có xác nhận” đã được chấp thuận';
        }
        if ($missing) {
            $this->fail('Chưa đủ điều kiện đóng.', $missing);
        }
        $now = now();
        $this->endAssignmentKeepingPeople($ticket);
        $ticket->fill(['resolution_summary' => $data['resolution_summary'], 'root_cause' => $data['root_cause'] ?? null, 'closed_at' => $now, 'closed_by' => $actor->id, 'close_reason' => $data['close_reason'], 'next_action' => null, 'next_action_at' => null]);
        $ticket->cycles()->where('cycle_no', $ticket->cycle_no)->update(['closed_at' => $now, 'closed_by' => $actor->id, 'close_reason' => $data['close_reason'], 'close_evidence' => $data['close_evidence'], 'summary' => $data['resolution_summary']]);
        $this->move($ticket, TicketStatus::Closed, $actor, 'closed', label('close_reasons', $data['close_reason']).": {$data['close_evidence']}");

        return ['message' => 'Đã đóng ticket.'];
    }

    /** Giữ nhóm và người đã làm trên hồ sơ để tra cứu, chỉ kết thúc lượt giao. */
    private function endAssignmentKeepingPeople(Ticket $ticket): void
    {
        $ticket->currentAssignment()->first()?->update(['ended_at' => now(), 'end_reason' => 'Đóng ticket']);
    }
}
