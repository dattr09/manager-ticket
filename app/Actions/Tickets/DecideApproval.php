<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Validation\Rule;

class DecideApproval extends TicketAction
{
    public bool $versioned = false;

    public function label(): string
    {
        return 'Ghi quyết định duyệt';
    }

    public function from(): array
    {
        return [...TicketStatus::working(), TicketStatus::Resolved];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('approvals.record') || $user->allows('approvals.decide');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'approval_id' => ['required', 'integer', Rule::exists('approvals', 'id')->where('ticket_id', $ticket->id)],
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'decided_by_party' => ['required', Rule::in(['customer', 'internal'])],
            'approver_name' => ['nullable', 'required_if:decided_by_party,customer', 'string', 'max:255'],
            'evidence' => ['required', 'string', 'max:5000'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $approval = $ticket->approvals()->findOrFail($data['approval_id']);
        if ($approval->decision !== 'pending') {
            $this->fail('Phiếu này đã có quyết định hoặc đã có bản mới hơn.');
        }
        $internal = $data['decided_by_party'] === 'internal';
        if ($internal && ! $actor->allows('approvals.decide')) {
            $this->fail('Duyệt nội bộ do trưởng nhóm hoặc PM thực hiện.');
        }
        if ($internal && $approval->kind === 'cost') {
            $this->fail('Báo giá phát sinh cần quyết định của khách.');
        }
        if (! $internal && in_array($approval->kind, ['closing', 'exception'], true)) {
            $this->fail('Loại phiếu này cần người có thẩm quyền nội bộ duyệt.');
        }
        $approval->update([
            'decision' => $data['decision'], 'decided_by_party' => $data['decided_by_party'], 'approver_name' => $internal ? $actor->name : $data['approver_name'],
            'decided_at' => now(), 'evidence' => $data['evidence'], 'recorded_by' => $actor->id,
        ]);
        $this->log($ticket, $actor, 'approval_decided', "{$approval->approver_name} ".($data['decision'] === 'approved' ? 'đồng ý' : 'từ chối')." {$approval->title} bản {$approval->version}: {$data['evidence']}", ['approval_id' => $approval->id]);
        $this->notifier->send([$ticket->support_owner_id, $ticket->assignee_id], 'approval_decided', "{$ticket->code}: phiếu ".($data['decision'] === 'approved' ? 'được duyệt' : 'bị từ chối'), $approval->title, $ticket, null, null, $actor->id);

        return ['message' => 'Đã ghi quyết định.'];
    }
}
