<?php

namespace App\Http\Controllers;

use App\Enums\TicketStatus;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\WaitingPeriod;
use App\Models\WorkLog;
use App\Services\Mail\InboundMail;
use App\Services\TicketFinder;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request, TicketFinder $finder, InboundMail $inbound)
    {
        $user = $request->user();
        if (! $user->allows('tickets.view')) {
            return redirect()->route($user->allows('reports.view') ? 'reports.index' : ($user->allows('admin.users') ? 'admin.users' : 'account.show'));
        }
        $views = ['urgent', 'overdue', 'due_soon', 'unassigned', 'unaccepted', 'customer_replied', 'ready_to_reply', 'waiting_due', 'mail_problem', 'today'];
        $counts = collect($views)->mapWithKeys(fn ($v) => [$v => $finder->count($user, $v)]);
        $load = $user->allows('tickets.assign') ? Ticket::visibleTo($user)->whereIn('tickets.status', TicketStatus::working())->whereNotNull('assignee_id')
            ->join('users', 'users.id', '=', 'tickets.assignee_id')->groupBy('users.id', 'users.name')
            ->select('users.id', 'users.name', DB::raw('COUNT(*) total'), DB::raw("SUM(tickets.status = 'WAITING') waiting"), DB::raw('SUM('.TicketFinder::DUE_SQL.' < UTC_TIMESTAMP(6)) overdue'))->orderByDesc('total')->limit(12)->get() : collect();

        return view('dashboard', [
            'counts' => $counts, 'load' => $load,
            'inboxNew' => $user->allows('inbox.manage') ? $inbound->visibleTo($user)->where('direction', 'in')->whereIn('state', ['unprocessed', 'needs_review'])->count() : null,
            'attention' => $finder->query($user, ['view' => 'open'])->with(['website.domains', 'assignee', 'team'])->limit(10)->get(),
        ]);
    }

    public function myWork(Request $request)
    {
        $user = $request->user();
        abort_unless($user->allows('tickets.view'), 403);
        $base = fn () => Ticket::with(['website.domains', 'team', 'assignee'])->orderByRaw("(is_urgent = 1 OR priority = 'P1') DESC")->orderByRaw(TicketFinder::DUE_SQL);

        return view('my-work', [
            'groups' => [
                'Chờ tôi nhận' => $base()->where('assignee_id', $user->id)->where('status', TicketStatus::Assigned)->get(),
                'Tôi đang làm' => $base()->where('assignee_id', $user->id)->whereIn('status', [TicketStatus::Accepted, TicketStatus::InProgress])->get(),
                'Cần tôi kiểm thử' => $base()->where('reviewer_id', $user->id)->where('status', TicketStatus::Testing)->get(),
                'Đang chờ' => $base()->where('status', TicketStatus::Waiting)->where(fn ($q) => $q->where('assignee_id', $user->id)->orWhere('support_owner_id', $user->id))->get(),
                'Tôi theo dõi với khách' => $base()->where('support_owner_id', $user->id)->open()->where('status', '<>', TicketStatus::Waiting)->get(),
            ],
            'timer' => WorkLog::with('ticket')->where('user_id', $user->id)->whereNull('ended_at')->whereNull('voided_at')->first(),
            'todaySeconds' => WorkLog::where('user_id', $user->id)->whereNull('voided_at')->where('started_at', '>=', CarbonImmutable::now(config('ticketing.timezone'))->startOfDay()->utc())->sum('seconds'),
        ]);
    }

    public function calendar(Request $request)
    {
        $user = $request->user();
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d']]);
        $from = CarbonImmutable::parse($request->query('from', 'now'), config('ticketing.timezone'))->startOfWeek()->startOfDay();
        $range = [$from->utc(), $from->addWeek()->utc()];
        $entries = collect();
        foreach (['next_action_at' => 'Hẹn', 'committed_due_at' => 'Hạn đã thống nhất', 'resolution_due_at' => 'Hạn SLA xử lý'] as $column => $name) {
            $entries = $entries->concat(Ticket::visibleTo($user)->open()->whereBetween("tickets.$column", $range)->with('website.domains')->get()
                ->map(fn ($t) => ['at' => $t->$column, 'type' => $name, 'title' => $column === 'next_action_at' ? $t->next_action : $t->subject, 'ticket' => $t, 'url' => route('tickets.show', $t)]));
        }
        $entries = $entries->concat(WaitingPeriod::whereNull('ended_at')->where('reason', 'WINDOW')->whereBetween('remind_at', $range)->whereHas('ticket', fn ($q) => $q->visibleTo($user))->with('ticket.website.domains')->get()
            ->map(fn ($w) => ['at' => $w->remind_at, 'type' => 'Lịch triển khai', 'title' => $w->request, 'ticket' => $w->ticket, 'url' => route('tickets.show', $w->ticket)]));
        $ids = $user->customerIds();
        $expiring = $user->allows('directory.view') ? Service::with('website.domains')->where('is_active', true)->whereBetween('ends_on', [now()->toDateString(), now()->addDays(60)->toDateString()])
            ->when($ids !== null, fn ($q) => $q->whereHas('website', fn ($w) => $w->whereIn('customer_id', $ids)))->orderBy('ends_on')->get() : collect();

        return view('calendar', ['from' => $from, 'days' => $entries->sortBy('at')->groupBy(fn ($e) => vn($e['at'], 'Y-m-d')), 'expiring' => $expiring]);
    }
}
