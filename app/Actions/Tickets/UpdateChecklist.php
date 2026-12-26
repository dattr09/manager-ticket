<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\ChecklistItem;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Validation\Rule;

class UpdateChecklist extends TicketAction
{
    public bool $versioned = false;

    public function label(): string
    {
        return 'Checklist';
    }

    public function from(): array
    {
        return [TicketStatus::New, TicketStatus::Assigned, TicketStatus::Accepted, TicketStatus::InProgress, TicketStatus::Waiting, TicketStatus::Testing];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.edit') || $user->id === $ticket->assignee_id || $user->id === $ticket->reviewer_id;
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'operation' => ['required', Rule::in(['done', 'undo', 'not_applicable', 'approve_na', 'add'])],
            'checklist_id' => ['nullable', 'required_unless:operation,add', 'integer', Rule::exists('checklist_items', 'id')->where('ticket_id', $ticket->id)],
            'item_id' => ['nullable', 'required_if:operation,add', 'integer', Rule::exists('ticket_items', 'id')->where('ticket_id', $ticket->id)],
            'text' => ['nullable', 'required_if:operation,add,not_applicable', 'string', 'max:1000'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        if ($data['operation'] === 'add') {
            ChecklistItem::create(['ticket_id' => $ticket->id, 'ticket_item_id' => $data['item_id'], 'label' => $data['text']]);

            return ['message' => 'Đã thêm bước.'];
        }
        $step = ChecklistItem::where('ticket_id', $ticket->id)->findOrFail($data['checklist_id']);
        if ($data['operation'] === 'approve_na' && (! $actor->allows('tickets.assign') || ! $step->na_reason)) {
            $this->fail('Bước không áp dụng cần lý do và do Support hoặc trưởng nhóm duyệt.');
        }
        $canApprove = $actor->allows('tickets.assign');
        $step->update(match ($data['operation']) {
            'done' => ['done_at' => now(), 'done_by' => $actor->id, 'result' => $data['text'] ?? null, 'na_reason' => null, 'na_approved_by' => null],
            'undo' => ['done_at' => null, 'done_by' => null, 'result' => null, 'na_reason' => null, 'na_approved_by' => null],
            'not_applicable' => ['done_at' => null, 'done_by' => null, 'na_reason' => $data['text'], 'na_approved_by' => $canApprove ? $actor->id : null],
            'approve_na' => ['na_approved_by' => $actor->id],
        });
        if ($data['operation'] !== 'done') {
            $this->log($ticket, $actor, 'checklist', ['undo' => 'Bỏ đánh dấu', 'not_applicable' => 'Không áp dụng', 'approve_na' => 'Duyệt không áp dụng'][$data['operation']].": {$step->label}".(! empty($data['text']) ? " ({$data['text']})" : ''));
        }

        return ['message' => 'Đã cập nhật checklist.'.($data['operation'] === 'not_applicable' && ! $canApprove ? ' Chờ Support hoặc trưởng nhóm duyệt.' : '')];
    }
}
