<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\TestHandoff;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Validation\Rule;

class SubmitForTesting extends TicketAction
{
    public function label(): string
    {
        return 'Chuyển kiểm thử';
    }

    public function from(): array
    {
        return [TicketStatus::InProgress];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->id === $ticket->assignee_id;
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'changes' => ['required', 'string', 'max:10000'],
            'build_ref' => ['nullable', 'string', 'max:255'],
            'environment' => ['required', Rule::in(['production', 'staging'])],
            'how_to_test' => ['required', 'string', 'max:10000'],
            'reviewer_id' => ['required', 'integer', 'exists:users,id'],
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer', Rule::exists('ticket_items', 'id')->where('ticket_id', $ticket->id)],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $reviewer = User::find($data['reviewer_id']);
        if (! $reviewer->is_active || ! $reviewer->allows('tickets.test')) {
            $this->fail('Người kiểm thử phải đang hoạt động và có quyền kiểm thử.');
        }
        $highRisk = $ticket->changes()->where('cycle_no', $ticket->cycle_no)->where('risk', 'high')->exists();
        if ($highRisk && $reviewer->id === $ticket->assignee_id) {
            $this->fail('Thay đổi rủi ro cao cần người kiểm thử khác người triển khai.');
        }
        $items = $ticket->items()->whereIn('id', $data['item_ids'])->with(['checklist', 'approvals', 'testRuns'])->get();
        $problems = [];
        foreach ($items as $item) {
            if ($item->status === 'withdrawn') {
                $problems[] = "Mục {$item->position} đã rút khỏi phạm vi.";
            }
            if ($item->requires_approval && ! CreateApproval::isApproved($item)) {
                $problems[] = "Mục {$item->position} chưa có phê duyệt cho phiên bản hiện tại.";
            }
            $open = $item->checklist->where('is_required', true)->reject->isSettled()->count();
            if ($open) {
                $problems[] = "Mục {$item->position} còn $open bước checklist bắt buộc.";
            }
        }
        if ($problems) {
            $this->fail('Chưa đủ điều kiện chuyển kiểm thử.', $problems);
        }
        foreach ($items as $item) {
            // Bàn giao lại một bản đã kiểm nghĩa là có bản sửa mới, kết quả cũ hết hiệu lực.
            $item->update(['status' => 'testing', 'revision' => $item->currentRun() ? $item->revision + 1 : $item->revision]);
        }
        $ticket->reviewer_id = $reviewer->id;
        TestHandoff::create(['ticket_id' => $ticket->id, 'cycle_no' => $ticket->cycle_no, 'reviewer_id' => $reviewer->id, 'submitted_by' => $actor->id] + array_intersect_key($data, array_flip(['changes', 'build_ref', 'environment', 'how_to_test'])));
        $this->stopTimers($ticket, $actor->id);
        $this->move($ticket, TicketStatus::Testing, $actor, 'submitted_test', "Chuyển {$reviewer->name} kiểm thử mục ".$items->pluck('position')->join(', '), ['environment' => $data['environment'], 'build_ref' => $data['build_ref'] ?? null]);
        $this->notifier->send([$reviewer->id, $ticket->support_owner_id], 'testing', "{$ticket->code} cần kiểm thử", $data['changes'], $ticket, null, null, $actor->id);

        return ['message' => "Đã chuyển {$reviewer->name} kiểm thử."];
    }
}
