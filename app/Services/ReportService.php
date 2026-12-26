<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\SlaTarget;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Models\WaitingPeriod;
use App\Services\Sla\SlaService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Số liệu mục 10.3. Kỳ là nửa khoảng [đầu ngày bắt đầu, đầu ngày sau ngày kết thúc) theo giờ Việt Nam. */
class ReportService
{
    public CarbonImmutable $from;

    public CarbonImmutable $to;

    public function __construct(private readonly SlaService $sla) {}

    public function period(string $from, string $to): self
    {
        $tz = config('ticketing.timezone');
        $this->from = CarbonImmutable::parse($from, $tz)->startOfDay()->utc();
        $this->to = CarbonImmutable::parse($to, $tz)->startOfDay()->addDay()->utc();

        return $this;
    }

    public function scope(User $user, array $filters): Builder
    {
        $query = Ticket::reportableTo($user);
        foreach (['customer' => 'customer_id', 'website' => 'website_id', 'team' => 'team_id', 'assignee' => 'assignee_id', 'category' => 'category_id', 'priority' => 'priority', 'scope_status' => 'scope_status'] as $param => $column) {
            if (filled($filters[$param] ?? null)) {
                $query->where("tickets.$column", $filters[$param]);
            }
        }

        return $query;
    }

    public function summary(Builder $scope): array
    {
        $ids = fn () => (clone $scope)->select('tickets.id');
        $cutoff = $this->to->min(now());
        $events = fn (string $type) => TicketEvent::whereIn('ticket_id', $ids())->where('type', $type)->where('created_at', '>=', $this->from)->where('created_at', '<', $this->to);

        return [
            'created' => (clone $scope)->where('tickets.created_at', '>=', $this->from)->where('tickets.created_at', '<', $this->to)->count(),
            'closed_tickets' => $events('closed')->distinct()->count('ticket_id'),
            'closed_times' => $events('closed')->count(),
            'open' => $this->openAt($scope, $cutoff),
            'cutoff' => $cutoff,
            'cancelled' => $events('cancelled')->get()->groupBy(fn ($e) => $e->data['reason'] ?? 'other')->map->count(),
            'sla' => ['first_response' => $this->sla($scope, 'first_response'), 'resolution' => $this->sla($scope, 'resolution'), 'eta' => $this->sla($scope, 'eta')],
            'work' => $this->work($scope),
            'waiting' => $this->waiting($scope),
            'reopen' => $this->reopen($scope),
            'quality' => $this->quality($scope, $events('test_failed')->count()),
        ];
    }

    /** Trạng thái tại một thời điểm, dựng lại từ lịch sử chứ không lấy trạng thái hiện tại. */
    private function openAt(Builder $scope, CarbonImmutable $at): array
    {
        $latest = DB::table('ticket_events')->whereIn('ticket_id', (clone $scope)->select('tickets.id'))->whereNotNull('to_status')->where('created_at', '<', $at)->groupBy('ticket_id')->selectRaw('MAX(id) id');
        $by = DB::table('ticket_events')->joinSub($latest, 'l', 'l.id', '=', 'ticket_events.id')->groupBy('to_status')->selectRaw('to_status, COUNT(*) total')->pluck('total', 'to_status');
        $working = collect($by)->except(['WAITING', 'RESOLVED', 'CLOSED', 'CANCELLED'])->sum();

        return ['working' => $working, 'waiting' => (int) ($by['WAITING'] ?? 0), 'resolved' => (int) ($by['RESOLVED'] ?? 0), 'total' => $working + (int) ($by['WAITING'] ?? 0) + (int) ($by['RESOLVED'] ?? 0)];
    }

    /** Mục tiêu đến hạn trong kỳ. Quá hạn chưa đạt tính trễ. Mẫu số 0 thì tỷ lệ là null. */
    private function sla(Builder $scope, string $type): array
    {
        $base = SlaTarget::whereIn('ticket_id', (clone $scope)->select('tickets.id'))->where('type', $type)->whereNotIn('state', ['cancelled', 'paused'])
            ->where('due_at', '>=', $this->from)->where('due_at', '<', $this->to->min(now()));
        $total = (clone $base)->count();
        $met = (clone $base)->whereNotNull('met_at')->whereNull('breached_at')->count();

        return ['total' => $total, 'met' => $met, 'late' => $total - $met, 'rate' => $total ? round($met * 100 / $total, 1) : null];
    }

    /** Giờ công thực chỉ lấy phần giao với kỳ, chia theo người và nhóm tại lúc làm. */
    private function work(Builder $scope): array
    {
        $overlap = 'TIMESTAMPDIFF(SECOND, GREATEST(work_logs.started_at, ?), LEAST(work_logs.ended_at, ?))';
        $bind = [$this->from, $this->to];
        $base = DB::table('work_logs')->whereIn('work_logs.ticket_id', (clone $scope)->select('tickets.id'))->whereNull('voided_at');
        $closed = (clone $base)->whereNotNull('ended_at')->where('started_at', '<', $this->to)->where('ended_at', '>', $this->from);

        return [
            'total' => (int) (clone $closed)->selectRaw("SUM($overlap) s", $bind)->value('s'),
            // Giờ tính phí được phân bổ theo tỷ lệ phần phiên nằm trong kỳ.
            'billable' => (int) (clone $closed)->whereNotNull('billable_seconds')->selectRaw("SUM(ROUND(billable_seconds * $overlap / work_logs.seconds)) s", $bind)->value('s'),
            'running' => (clone $base)->whereNull('ended_at')->count(),
            'by_user' => (clone $closed)->join('users', 'users.id', '=', 'work_logs.user_id')->groupBy('users.id', 'users.name')->selectRaw("users.name, SUM($overlap) seconds", $bind)->orderByDesc('seconds')->get(),
            'by_team' => (clone $closed)->leftJoin('teams', 'teams.id', '=', 'work_logs.team_id')->groupBy('teams.id', 'teams.name')->selectRaw("COALESCE(teams.name, 'Chưa có nhóm') name, SUM($overlap) seconds", $bind)->orderByDesc('seconds')->get(),
            'by_kind' => (clone $closed)->groupBy('work_logs.kind')->selectRaw("work_logs.kind, SUM($overlap) seconds", $bind)->orderByDesc('seconds')->get(),
        ];
    }

    private function waiting(Builder $scope): Collection
    {
        $end = $this->to->min(now());
        $periods = WaitingPeriod::whereIn('ticket_id', (clone $scope)->select('tickets.id'))->where('started_at', '<', $end)->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $this->from))->get();
        $targets = SlaTarget::whereIn('ticket_id', $periods->pluck('ticket_id')->unique())->where('type', 'resolution')->get()->keyBy(fn ($t) => "{$t->ticket_id}:{$t->cycle_no}");

        return $periods->groupBy(fn ($p) => "{$p->reason}|{$p->waiting_for}")->map(function ($group) use ($end, $targets) {
            $total = $excluded = 0;
            foreach ($group as $period) {
                $from = $period->started_at->max($this->from);
                $to = ($period->ended_at ?? $end)->min($end);
                $total += max(0, $to->getTimestamp() - $from->getTimestamp());
                $target = $targets->get("{$period->ticket_id}:{$period->cycle_no}");
                if ($target && in_array($period->reason, $target->snapshot['pause_reasons']['resolution'] ?? [], true)) {
                    $excluded += $this->sla->calculator($target->snapshot)->between($from, $to);
                }
            }

            return ['reason' => $group[0]->reason, 'waiting_for' => $group[0]->waiting_for, 'count' => $group->count(), 'seconds' => $total, 'excluded' => $excluded];
        })->sortByDesc('seconds')->values();
    }

    /** Các mã gửi kết quả lần đầu trong kỳ, tỷ lệ đã mở lại ít nhất một lần tính đến nay. */
    private function reopen(Builder $scope): array
    {
        $first = TicketEvent::whereIn('ticket_id', (clone $scope)->select('tickets.id'))->where('to_status', TicketStatus::Resolved->value)->groupBy('ticket_id')
            ->havingRaw('MIN(created_at) >= ? AND MIN(created_at) < ?', [$this->from, $this->to])->pluck('ticket_id');
        $reopened = TicketEvent::whereIn('ticket_id', $first)->where('type', 'reopened')->distinct()->count('ticket_id');

        return ['base' => $first->count(), 'reopened' => $reopened, 'rate' => $first->count() ? round($reopened * 100 / $first->count(), 1) : null];
    }

    private function quality(Builder $scope, int $failedTests): array
    {
        $open = (clone $scope)->open();

        return [
            'Số lần kiểm thử trả sửa trong kỳ' => $failedTests,
            'Ticket có thư gửi lỗi chưa xử lý' => app(TicketFinder::class)->quick(clone $scope, 'mail_problem')->count(),
            'Ticket đang mở không có hẹn tiếp theo' => (clone $open)->whereNull('tickets.next_action_at')->count(),
            'Hạng mục đang kiểm chưa có bằng chứng' => DB::table('ticket_items')->where('ticket_items.status', 'testing')->whereIn('ticket_id', (clone $open)->select('tickets.id'))
                ->whereNotExists(fn ($q) => $q->from('test_runs')->whereColumn('test_runs.ticket_item_id', 'ticket_items.id')->whereColumn('test_runs.item_revision', 'ticket_items.revision'))->count(),
            'repeats' => (clone $scope)->where('tickets.status', '<>', TicketStatus::Cancelled)->where('tickets.received_at', '>=', $this->from)->where('tickets.received_at', '<', $this->to)
                ->join('categories', 'categories.id', '=', 'tickets.category_id')->join('websites', 'websites.id', '=', 'tickets.website_id')
                ->groupBy('websites.id', 'websites.name', 'categories.id', 'categories.code', 'categories.name')->havingRaw('COUNT(*) > 1')
                ->selectRaw('websites.name website, categories.code, categories.name category, COUNT(*) total')->orderByDesc('total')->limit(10)->toBase()->get(),
        ];
    }

    /** Các ticket nhận hoặc còn mở trong kỳ, dùng cho bảng chi tiết và bản xuất nội bộ. */
    public function rows(Builder $scope): Builder
    {
        return $scope->where('tickets.received_at', '<', $this->to)
            ->where(fn ($q) => $q->where('tickets.received_at', '>=', $this->from)->orWhereNull('tickets.closed_at')->orWhere('tickets.closed_at', '>=', $this->from))
            ->with(['website.domains', 'customer', 'team', 'assignee', 'supportOwner', 'openWaiting', 'slaTargets'])
            ->withSum(['workLogs as work_seconds' => fn ($q) => $q->whereNull('voided_at')], 'seconds')->orderBy('tickets.id');
    }

    public function slaText(Ticket $ticket): string
    {
        if ($ticket->slaTargets->isEmpty()) {
            return 'Chưa thiết lập SLA';
        }

        return $ticket->slaTargets->where('cycle_no', $ticket->cycle_no)->map(fn ($t) => label('sla_types', $t->type).': '.match (true) {
            $t->breached_at !== null => 'trễ', $t->state === 'met' => 'đúng hạn', $t->state === 'paused' => 'tạm dừng', $t->state === 'cancelled' => 'đã hủy', default => 'còn hạn',
        })->join('; ');
    }

    /** Ô bắt đầu bằng ký tự công thức được thêm dấu nháy để bảng tính không thực thi. */
    public static function csvCell(mixed $value): string
    {
        $text = (string) $value;

        return preg_match('/^\s*[=+\-@\t\r]/u', $text) && ! is_numeric($text) ? "'".$text : $text;
    }
}
