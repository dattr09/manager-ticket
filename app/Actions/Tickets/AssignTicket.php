<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Assignment;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Mail\OutboundMail;
use App\Services\Notifier;
use App\Services\Sla\SlaService;

class AssignTicket extends TicketAction
{
    public function __construct(SlaService $sla, Notifier $notifier, private readonly OutboundMail $mailer)
    {
        parent::__construct($sla, $notifier);
    }

    public function label(): string
    {
        return 'Giao việc';
    }

    public function from(): array
    {
        return [TicketStatus::New, TicketStatus::Assigned, TicketStatus::Accepted, TicketStatus::InProgress, TicketStatus::Testing];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.assign');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'team_id' => ['required_without:team_code', 'nullable', 'integer', 'exists:teams,id'],
            'team_code' => ['nullable', 'string', 'exists:teams,code'],
            'assignee_id' => ['required', 'integer', 'exists:users,id'],
            'handover' => [$ticket->assignee_id ? 'required' : 'nullable', 'string', 'max:5000'],
            'notify_email' => ['boolean'],
            'no_email_reason' => ['nullable', 'string', 'max:500'],
            'is_urgent' => ['boolean'],
            'urgent_reason' => ['nullable', 'required_if_accepted:is_urgent', 'string', 'max:500'],
            'accept_due_at' => ['nullable', 'date'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $team = Team::query()->when($data['team_id'] ?? null, fn ($q, $id) => $q->whereKey($id), fn ($q) => $q->where('code', $data['team_code']))->first();
        $assignee = User::find($data['assignee_id']);
        if (! $team->is_active || ! $this->eligible($assignee, $team->id)) {
            $this->fail('Người nhận phải đang hoạt động, có quyền xử lý và thuộc đúng nhóm đã chọn.');
        }
        if ($ticket->assignee_id === $assignee->id && $ticket->team_id === $team->id) {
            $this->fail('Ticket đang được giao cho đúng người này.');
        }
        $email = (bool) ($data['notify_email'] ?? false);
        if ($email && ! $assignee->email_verified_at) {
            $this->fail('Email của người nhận chưa xác minh. Hãy bỏ chọn gửi email, ghi lý do và giao bằng thông báo trong web.');
        }
        if (! $email && blank($data['no_email_reason'] ?? null)) {
            $this->fail('Hãy ghi lý do khi giao việc không kèm email.');
        }

        $transfer = $ticket->currentAssignment()->first() !== null;
        $oldAssigneeId = $ticket->assignee_id;
        $oldTeam = $ticket->team?->name;
        if ($transfer) {
            $this->stopTimers($ticket, $oldAssigneeId);
            if ($ticket->status === TicketStatus::Testing) {
                $this->stopTimers($ticket, $ticket->reviewer_id);
                $ticket->items()->where('status', 'testing')->update(['status' => 'doing']);
            }
            $this->endAssignment($ticket, 'Chuyển sang '.$team->name.' / '.$assignee->name);
        }

        if (! empty($data['is_urgent'])) {
            $ticket->fill(['is_urgent' => true, 'urgent_reason' => $data['urgent_reason'], 'urgent_by' => $actor->id, 'urgent_at' => now()]);
        }
        $assignment = Assignment::create([
            'ticket_id' => $ticket->id,
            'cycle_no' => $ticket->cycle_no,
            'team_id' => $team->id,
            'assignee_id' => $assignee->id,
            'assigned_by' => $actor->id,
            'handover' => $data['handover'] ?? null,
            'assigned_at' => now(),
            'accept_due_at' => from_vn($data['accept_due_at'] ?? null) ?? now()->addMinutes(config('ticketing.reminders.accept_minutes')),
        ]);
        $ticket->fill(['team_id' => $team->id, 'assignee_id' => $assignee->id, 'reviewer_id' => null]);
        $ticket->setRelation('team', $team)->setRelation('assignee', $assignee);

        $this->move($ticket, TicketStatus::Assigned, $actor, $transfer ? 'transferred' : 'assigned',
            ($transfer ? "Chuyển từ $oldTeam sang " : 'Giao cho ')."{$team->name} / {$assignee->name}".($ticket->is_urgent ? '. Khẩn: '.$ticket->urgent_reason : ''),
            array_filter(['assignment_id' => $assignment->id, 'handover' => $data['handover'] ?? null, 'no_email_reason' => $email ? null : $data['no_email_reason'], 'is_urgent' => $ticket->is_urgent, 'urgent_reason' => $ticket->urgent_reason]));

        $title = ($ticket->is_urgent || $ticket->priority === 'P1' ? '[KHẨN] ' : '')."Việc mới cần nhận: {$ticket->code}";
        $this->notifier->send([$assignee->id], 'assigned', $title, $ticket->subject, $ticket, route('tickets.show', $ticket, false)."?assignment={$assignment->id}", "assignment:{$assignment->id}");
        $this->notifier->send([$oldAssigneeId, $ticket->support_owner_id], 'transferred', "{$ticket->code} đã giao cho {$team->name} / {$assignee->name}", $ticket->subject, $ticket, null, "assignment-cc:{$assignment->id}", $actor->id === $assignee->id ? null : $assignee->id);
        if ($ticket->is_urgent || $ticket->priority === 'P1') {
            $this->notifier->send($this->notifier->leadIds($ticket), 'urgent', "[KHẨN] {$ticket->code} · {$ticket->subject}", $ticket->urgent_reason ?? 'Ưu tiên P1', $ticket, null, "urgent:{$assignment->id}", $assignee->id);
        }
        if ($email) {
            $this->mailer->queueAssignmentMail($ticket, $assignment, $actor);
        }

        return ['assignment_id' => $assignment->id, 'notification' => 'created', 'email' => $email ? 'queued' : 'skipped', 'message' => "Đã giao cho {$assignee->name}.".($email ? ' Email đang chờ gửi.' : '')];
    }
}
