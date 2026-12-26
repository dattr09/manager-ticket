<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Thông báo trong web. Khóa chống lặp bảo đảm mỗi người nhận một sự kiện đúng một lần. */
class Notifier
{
    /** @param iterable<int|null> $userIds */
    public function send(iterable $userIds, string $type, string $title, ?string $body = null, ?Ticket $ticket = null, ?string $url = null, ?string $dedupe = null, ?int $except = null): int
    {
        $ids = User::active()->whereIn('id', collect($userIds)->filter()->unique()->reject(fn ($id) => $id === $except)->values())->pluck('id');
        $rows = $ids->map(fn ($id) => [
            'user_id' => $id,
            'ticket_id' => $ticket?->id,
            'type' => $type,
            'title' => mb_substr($title, 0, 500),
            'body' => $body === null ? null : mb_substr($body, 0, 1000),
            'url' => $url ?? ($ticket ? route('tickets.show', $ticket, false) : null),
            'dedupe_key' => $dedupe ? "$dedupe:$id" : null,
            'created_at' => now()->format('Y-m-d H:i:s.u'),
            'updated_at' => now()->format('Y-m-d H:i:s.u'),
        ])->all();

        return $rows ? DB::table((new Notification)->getTable())->insertOrIgnore($rows) : 0;
    }

    /** Trưởng nhóm của nhóm đang giữ ticket, nếu không có thì mọi trưởng nhóm được xem khách này. */
    public function leadIds(Ticket $ticket): Collection
    {
        $leads = $ticket->team_id ? DB::table('team_members')->where('team_id', $ticket->team_id)->where('is_lead', true)->pluck('user_id') : collect();

        return $leads->isNotEmpty() ? $leads : User::active()
            ->whereIn('id', DB::table('user_roles')->where('role', 'lead')->select('user_id'))->get()
            ->filter(fn (User $u) => $u->canSeeCustomer($ticket->customer_id))->pluck('id')->values();
    }
}
