<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Exceptions\BusinessException;
use App\Models\Assignment;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Models\WorkLog;
use App\Services\Notifier;
use App\Services\Sla\SlaService;

/**
 * Một lệnh nghiệp vụ trên ticket. TicketCommandBus lo khóa, phiên bản, quyền, bước hiện tại
 * và chống gửi lặp, lớp con chỉ mô tả điều kiện và tác động.
 */
abstract class TicketAction
{
    /** Lệnh thay đổi trạng thái hoặc thỏa thuận phải kèm expected_version. */
    public bool $versioned = true;

    public function __construct(protected SlaService $sla, protected Notifier $notifier) {}

    abstract public function label(): string;

    /** @return list<TicketStatus> */
    abstract public function from(): array;

    abstract public function permitted(User $user, Ticket $ticket): bool;

    abstract public function handle(Ticket $ticket, User $actor, array $data): array;

    public function rules(Ticket $ticket): array
    {
        return [];
    }

    protected function log(Ticket $ticket, ?User $actor, string $type, string $summary, array $data = [], ?TicketStatus $from = null): TicketEvent
    {
        return self::event($ticket, $actor, $type, $summary, $data, $from);
    }

    public static function event(Ticket $ticket, ?User $actor, string $type, string $summary, array $data = [], ?TicketStatus $from = null): TicketEvent
    {
        return TicketEvent::create([
            'ticket_id' => $ticket->id,
            'cycle_no' => $ticket->cycle_no,
            'actor_id' => $actor?->id,
            'type' => $type,
            'from_status' => $from?->value,
            'to_status' => $from || $type === 'created' ? $ticket->status->value : null,
            'summary' => mb_substr($summary, 0, 1000),
            'data' => $data ?: null,
            'created_at' => now(),
        ]);
    }

    protected function move(Ticket $ticket, TicketStatus $to, User $actor, string $type, string $summary, array $data = []): void
    {
        $from = $ticket->status;
        $ticket->status = $to;
        $ticket->save();
        $this->log($ticket, $actor, $type, $summary, $data, $from);
    }

    protected function endAssignment(Ticket $ticket, string $reason): ?Assignment
    {
        $current = $ticket->currentAssignment()->first();
        $current?->update(['ended_at' => now(), 'end_reason' => mb_substr($reason, 0, 1000)]);
        $ticket->team_id = null;
        $ticket->assignee_id = null;

        return $current;
    }

    /** Dừng bộ đếm đang chạy trên ticket. Bỏ trống người là dừng của mọi người. */
    protected function stopTimers(Ticket $ticket, ?int $userId = null): void
    {
        WorkLog::where('ticket_id', $ticket->id)->whereNull('ended_at')->whereNull('voided_at')
            ->when($userId, fn ($q) => $q->where('user_id', $userId))->get()
            ->each(fn (WorkLog $log) => self::stopLog($log));
    }

    public static function stopLog(WorkLog $log): void
    {
        $end = now()->toImmutable()->max($log->started_at->addSecond());
        $log->update(['ended_at' => $end, 'seconds' => $end->getTimestamp() - $log->started_at->getTimestamp()]);
    }

    protected function isSupport(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.reply') || $ticket->support_owner_id === $user->id;
    }

    /** Người chịu trách nhiệm bước hiện tại: người kiểm khi đang test, người xử lý ở các bước còn lại. */
    protected function isStepOwner(User $user, Ticket $ticket): bool
    {
        return $user->id === ($ticket->status === TicketStatus::Testing ? $ticket->reviewer_id : $ticket->assignee_id);
    }

    protected function eligible(?User $user, ?int $teamId): bool
    {
        return $user && $teamId && $user->is_active && $user->allows('tickets.handle') && $user->teams()->whereKey($teamId)->where('is_active', true)->exists();
    }

    protected function fail(string $message, array $details = []): never
    {
        throw new BusinessException($message, 422, $details);
    }

    protected function conflict(string $message): never
    {
        throw BusinessException::conflict($message);
    }
}
