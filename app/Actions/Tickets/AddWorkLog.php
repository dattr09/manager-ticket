<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Validation\Rule;

class AddWorkLog extends TicketAction
{
    public bool $versioned = false;

    public function label(): string
    {
        return 'Nhập bù giờ công';
    }

    public function from(): array
    {
        return TicketStatus::cases();
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('worklogs.write') && ($this->isSupport($user, $ticket) || in_array($user->id, [$ticket->assignee_id, $ticket->reviewer_id], true) || $ticket->participants()->where('user_id', $user->id)->where('can_work', true)->exists());
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'work_kind' => ['required', Rule::in(array_keys(config('ticketing.work_kinds')))],
            'item_id' => ['nullable', 'integer', Rule::exists('ticket_items', 'id')->where('ticket_id', $ticket->id)],
            'started_at' => ['required', 'date'],
            'ended_at' => ['required', 'date', 'after:started_at'],
            'description' => ['required', 'string', 'max:1000'],
            'manual_reason' => ['required', 'string', 'max:500'],
            'replaces_id' => ['nullable', 'integer', Rule::exists('work_logs', 'id')->where('ticket_id', $ticket->id)],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        User::whereKey($actor->id)->lockForUpdate()->first();
        $start = from_vn($data['started_at']);
        $end = from_vn($data['ended_at']);
        if ($end->isFuture() || $start->diffInHours($end) > 16) {
            $this->fail('Khoảng giờ phải nằm trong quá khứ và không quá 16 giờ.');
        }
        $old = null;
        if (! empty($data['replaces_id'])) {
            $old = $ticket->workLogs()->where('user_id', $actor->id)->whereNull('voided_at')->whereNotNull('ended_at')->find($data['replaces_id']);
            if (! $old) {
                $this->fail('Chỉ điều chỉnh được phiên đã dừng của chính bạn.');
            }
        }
        $overlap = WorkLog::with('ticket')->where('user_id', $actor->id)->whereNull('voided_at')->when($old, fn ($q) => $q->whereKeyNot($old->id))
            ->where('started_at', '<', $end)->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $start))->first();
        if ($overlap) {
            $this->fail('Trùng giờ với phiên '.vn($overlap->started_at).' của '.$overlap->ticket->code.'.');
        }
        $log = WorkLog::create([
            'ticket_id' => $ticket->id, 'ticket_item_id' => $data['item_id'] ?? null, 'user_id' => $actor->id, 'team_id' => $old?->team_id ?? StartTimer::teamOf($ticket, $actor), 'kind' => $data['work_kind'],
            'started_at' => $start, 'ended_at' => $end, 'seconds' => $end->getTimestamp() - $start->getTimestamp(), 'description' => $data['description'], 'manual_reason' => $data['manual_reason'],
        ]);
        $old?->update(['voided_at' => now(), 'replaced_by_id' => $log->id]);
        $this->log($ticket, $actor, 'work_log', ($old ? 'Điều chỉnh' : 'Nhập bù').' '.hms($log->seconds)." giờ công: {$data['manual_reason']}", ['work_log_id' => $log->id, 'replaces' => $old?->id]);

        return ['message' => 'Đã lưu giờ công.'];
    }
}
