<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Exceptions\BusinessException;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Validation\Rule;

class StartTimer extends TicketAction
{
    public bool $versioned = false;

    public function label(): string
    {
        return 'Bấm giờ';
    }

    public function from(): array
    {
        return [TicketStatus::Accepted, TicketStatus::InProgress, TicketStatus::Testing, TicketStatus::ReadyToReply, TicketStatus::New];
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
            'description' => ['nullable', 'string', 'max:1000'],
            'switch' => ['boolean'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        self::start($ticket, $actor, $data['work_kind'], $data['item_id'] ?? null, $data['description'] ?? null, ! empty($data['switch']));

        return ['message' => 'Bộ đếm đang chạy.'];
    }

    public static function start(Ticket $ticket, User $user, string $kind, ?int $itemId = null, ?string $description = null, bool $switch = false): WorkLog
    {
        User::whereKey($user->id)->lockForUpdate()->first();
        $running = WorkLog::with('ticket')->where('user_id', $user->id)->whereNull('ended_at')->whereNull('voided_at')->first();
        if ($running && ! $switch) {
            throw BusinessException::conflict("Bộ đếm của bạn đang chạy ở {$running->ticket->code}. Hãy dừng hoặc chọn chuyển bộ đếm.");
        }
        if ($running) {
            self::stopLog($running);
        }

        return WorkLog::create([
            'ticket_id' => $ticket->id, 'ticket_item_id' => $itemId, 'user_id' => $user->id, 'kind' => $kind, 'description' => $description,
            'team_id' => self::teamOf($ticket, $user), 'started_at' => $running ? now()->max($running->ended_at) : now(),
        ]);
    }

    /** Nhóm tại thời điểm làm: nhóm đang giữ ticket nếu người này thuộc nhóm đó, nếu không lấy nhóm đầu tiên của họ. */
    public static function teamOf(Ticket $ticket, User $user): ?int
    {
        $teams = $user->teams()->orderBy('teams.id')->pluck('teams.id');

        return $teams->contains($ticket->team_id) ? $ticket->team_id : $teams->first();
    }
}
