<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WebsiteDomain;
use Illuminate\Database\Eloquent\Builder;

/** Bộ lọc dùng chung cho danh sách, tổng quan và việc của tôi, để số đếm luôn khớp danh sách. */
class TicketFinder
{
    public const QUICK = [
        'open' => 'Đang mở',
        'urgent' => 'Khẩn',
        'unassigned' => 'Chưa giao',
        'unaccepted' => 'Chưa nhận',
        'customer_replied' => 'Khách vừa trả lời',
        'due_soon' => 'Sắp trễ',
        'overdue' => 'Quá hạn',
        'mail_problem' => 'Gửi thư lỗi',
        'waiting_due' => 'Chờ đến hẹn',
        'ready_to_reply' => 'Chờ phản hồi khách',
        'today' => 'Hẹn hôm nay',
        'closed' => 'Đã đóng',
        'all' => 'Tất cả',
    ];

    public const SORTS = ['due' => 'Hạn gần nhất', 'received' => 'Mới nhận', 'updated' => 'Mới cập nhật', 'priority' => 'Ưu tiên'];

    /** Hạn gần nhất trong SQL, cùng quy tắc với Ticket::nearestDue(). */
    public const DUE_SQL = "LEAST(COALESCE(tickets.next_action_at, '9999-12-31'), IF(tickets.first_response_at IS NULL, COALESCE(tickets.first_response_due_at, '9999-12-31'), '9999-12-31'), IF(tickets.resolved_at IS NULL, COALESCE(tickets.resolution_due_at, '9999-12-31'), '9999-12-31'), IF(tickets.resolved_at IS NULL, COALESCE(tickets.committed_due_at, '9999-12-31'), '9999-12-31'))";

    public function query(User $user, array $filters): Builder
    {
        $query = Ticket::visibleTo($user);
        $this->quick($query, $filters['view'] ?? (empty($filters['status']) ? 'open' : 'all'));
        foreach (['priority' => 'priority', 'team' => 'team_id', 'assignee' => 'assignee_id', 'support' => 'support_owner_id', 'customer' => 'customer_id', 'website' => 'website_id', 'category' => 'category_id'] as $param => $column) {
            if (filled($filters[$param] ?? null)) {
                $query->where("tickets.$column", $filters[$param]);
            }
        }
        if (! empty($filters['status']) && ($status = TicketStatus::tryFrom($filters['status']))) {
            $query->where('tickets.status', $status);
        }
        if (filled($filters['tag'] ?? null)) {
            $query->whereHas('tags', fn ($q) => $q->where('name', mb_strtolower(trim($filters['tag']))));
        }
        if (filled($filters['q'] ?? null)) {
            $this->search($query, trim($filters['q']));
        }
        match ($filters['sort'] ?? 'due') {
            'received' => $query->orderByDesc('tickets.received_at'),
            'updated' => $query->orderByDesc('tickets.updated_at'),
            'priority' => $query->orderBy('tickets.priority')->orderByRaw(self::DUE_SQL),
            default => $query->orderByRaw("(tickets.is_urgent = 1 OR tickets.priority = 'P1') DESC")->orderByRaw(self::DUE_SQL),
        };

        return $query->orderBy('tickets.id');
    }

    public function count(User $user, string $view): int
    {
        return $this->quick(Ticket::visibleTo($user), $view)->count();
    }

    public function quick(Builder $query, string $view): Builder
    {
        $now = now();
        $endOfDay = $now->copy()->setTimezone(config('ticketing.timezone'))->endOfDay()->utc();

        return match ($view) {
            'all' => $query,
            'closed' => $query->whereIn('tickets.status', [TicketStatus::Closed, TicketStatus::Cancelled]),
            'urgent' => $query->open()->where(fn ($q) => $q->where('tickets.is_urgent', true)->orWhere('tickets.priority', 'P1')),
            'unassigned' => $query->where('tickets.status', TicketStatus::New),
            'unaccepted' => $query->where('tickets.status', TicketStatus::Assigned),
            'customer_replied' => $query->whereExists(fn ($q) => $q->from('ticket_messages')->join('messages', 'messages.id', '=', 'ticket_messages.message_id')->whereColumn('ticket_messages.ticket_id', 'tickets.id')->where('messages.direction', 'in')->whereNull('ticket_messages.handled_at')),
            'due_soon' => $query->open()->whereRaw(self::DUE_SQL.' BETWEEN ? AND ?', [$now, $now->copy()->addHours(4)]),
            'overdue' => $query->open()->whereRaw(self::DUE_SQL.' < ?', [$now]),
            'today' => $query->open()->whereBetween('tickets.next_action_at', [$now, $endOfDay]),
            'mail_problem' => $query->whereExists(fn ($q) => $q->from('ticket_messages')->join('messages', 'messages.id', '=', 'ticket_messages.message_id')->whereColumn('ticket_messages.ticket_id', 'tickets.id')->where('messages.direction', 'out')->whereIn('messages.state', ['failed', 'unknown', 'bounced'])->where(fn ($w) => $w->where('messages.state', '<>', 'bounced')->orWhere('tickets.delivery_failed', true))),
            'waiting_due' => $query->where('tickets.status', TicketStatus::Waiting)->where('tickets.next_action_at', '<=', $endOfDay),
            'ready_to_reply' => $query->where('tickets.status', TicketStatus::ReadyToReply),
            default => $query->open(),
        };
    }

    private function search(Builder $query, string $term): void
    {
        $like = '%'.addcslashes($term, '%_\\').'%';
        $domain = '%'.addcslashes(WebsiteDomain::normalize($term), '%_\\').'%';
        $query->where(fn ($q) => $q
            ->where('tickets.code', 'like', $like)
            ->orWhere('tickets.legacy_ref', 'like', $like)
            ->orWhere('tickets.subject', 'like', $like)
            ->orWhere('tickets.description', 'like', $like)
            ->orWhere('tickets.sender_email', 'like', $like)
            ->orWhere('tickets.sender_name', 'like', $like)
            ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like))
            ->orWhereIn('tickets.website_id', WebsiteDomain::where('domain', 'like', $domain)->select('website_id')));
    }
}
