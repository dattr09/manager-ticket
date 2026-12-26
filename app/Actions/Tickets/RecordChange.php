<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\ChangeRecord;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Validation\Rule;

class RecordChange extends TicketAction
{
    public bool $versioned = false;

    public function label(): string
    {
        return 'Ghi thay đổi, triển khai';
    }

    public function from(): array
    {
        return [TicketStatus::InProgress, TicketStatus::Testing, TicketStatus::ReadyToReply, TicketStatus::Resolved];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->id === $ticket->assignee_id || $user->allows('tickets.assign');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'environment' => ['required', Rule::in(['production', 'staging'])],
            'risk' => ['required', Rule::in(['normal', 'high'])],
            'summary' => ['required', 'string', 'max:5000'],
            'build_ref' => ['nullable', 'string', 'max:255'],
            'approver' => ['nullable', 'required_if:environment,production', 'string', 'max:255'],
            'backup_ref' => ['nullable', 'required_if:risk,high', 'string', 'max:500'],
            'rollback_plan' => ['nullable', 'required_if:risk,high', 'string', 'max:5000'],
            'stop_criteria' => ['nullable', 'required_if:risk,high', 'string', 'max:2000'],
            'deployed_at' => ['required', 'date'],
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer', Rule::exists('ticket_items', 'id')->where('ticket_id', $ticket->id)],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $at = from_vn($data['deployed_at']);
        if ($at->gt(now()->addMinutes(5))) {
            $this->fail('Bản ghi này dành cho thay đổi đã thực hiện. Lịch sắp tới hãy dùng “Đặt chờ” với lý do chờ lịch triển khai.');
        }
        $items = $ticket->items()->whereIn('id', $data['item_ids'])->with('approvals')->get();
        $blocked = $items->filter(fn ($item) => $item->requires_approval && ! CreateApproval::isApproved($item));
        if ($blocked->isNotEmpty()) {
            $this->fail('Có mục chưa được duyệt nên chưa thể triển khai.', $blocked->map(fn ($i) => "Mục {$i->position}: {$i->title}")->all());
        }
        $change = ChangeRecord::create([
            'ticket_id' => $ticket->id, 'cycle_no' => $ticket->cycle_no, 'performed_by' => $actor->id, 'deployed_at' => $at, 'item_ids' => $items->pluck('id')->all(),
        ] + array_intersect_key($data, array_flip(['environment', 'risk', 'summary', 'build_ref', 'approver', 'backup_ref', 'rollback_plan', 'stop_criteria'])));
        self::invalidateTests($ticket, $change->item_ids);
        $this->log($ticket, $actor, 'change', "Triển khai {$data['environment']}: {$data['summary']}".(! empty($data['build_ref']) ? " ({$data['build_ref']})" : ''), ['change_id' => $change->id, 'risk' => $data['risk']]);
        $this->notifier->send([$ticket->support_owner_id, $ticket->reviewer_id], 'change', "{$ticket->code}: có bản triển khai mới, cần kiểm lại", $data['summary'], $ticket, null, null, $actor->id);

        return ['message' => 'Đã ghi thay đổi. Kết quả kiểm cũ của các mục liên quan không còn hiệu lực.'];
    }

    public static function invalidateTests(Ticket $ticket, array $itemIds): void
    {
        $status = $ticket->status === TicketStatus::Testing ? 'testing' : 'doing';
        $ticket->items()->whereIn('id', $itemIds)->where('status', '<>', 'withdrawn')->with('testRuns')->get()
            ->each(fn ($item) => $item->update($item->currentRun() ? ['revision' => $item->revision + 1, 'status' => $status] : []));
    }
}
