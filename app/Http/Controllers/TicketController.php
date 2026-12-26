<?php

namespace App\Http\Controllers;

use App\Actions\Tickets\CloseChecklist;
use App\Actions\Tickets\CreateTicket;
use App\Actions\Tickets\TicketCommandBus;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Message;
use App\Models\SavedFilter;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Website;
use App\Models\WorkLog;
use App\Services\Mail\InboundMail;
use App\Services\Sla\SlaService;
use App\Services\TicketFinder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TicketController extends Controller
{
    private const FILTERS = ['view', 'q', 'status', 'priority', 'team', 'assignee', 'support', 'customer', 'website', 'category', 'tag', 'sort'];

    public function index(Request $request, TicketFinder $finder)
    {
        $user = $request->user();
        $request->validate(array_fill_keys(self::FILTERS, ['nullable', 'string', 'max:200']));
        $filters = array_filter($request->only(self::FILTERS), 'filled');
        $tickets = $finder->query($user, $filters)->with(['website.domains', 'team', 'assignee', 'customer'])
            ->withCount(['unhandledMessages as unhandled_count'])->paginate(25)->withQueryString();
        if ($request->expectsJson()) {
            return response()->json($tickets->through(fn (Ticket $t) => $this->summary($t)));
        }
        $request->session()->put('tickets_url', $request->fullUrl());

        return view('tickets.index', [
            'tickets' => $tickets, 'filters' => $filters, 'teams' => Team::orderBy('name')->get(), 'people' => $this->people(),
            'categories' => Category::orderBy('code')->get(), 'customers' => $this->customers($user),
            'saved' => SavedFilter::where('user_id', $user->id)->orderBy('name')->get(),
        ]);
    }

    public function saveFilter(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'filters' => ['required', 'json', 'max:2000']]);
        $filters = array_filter(array_intersect_key(json_decode($data['filters'], true) ?: [], array_flip(self::FILTERS)), 'is_string');
        SavedFilter::updateOrCreate(['user_id' => $request->user()->id, 'name' => $data['name']], ['filters' => $filters]);

        return back()->with('success', 'Đã lưu bộ lọc.');
    }

    public function deleteFilter(Request $request, SavedFilter $filter)
    {
        abort_unless($filter->user_id === $request->user()->id, 404);
        $filter->delete();

        return back()->with('success', 'Đã xóa bộ lọc.');
    }

    public function create(Request $request, InboundMail $inbound)
    {
        $user = $request->user();
        $message = $request->integer('message') ? $inbound->visibleTo($user)->with('ownFiles')->findOrFail($request->integer('message')) : null;
        $website = Website::whereNull('archived_at')->find($request->integer('website') ?: $message?->website_id);

        return view('tickets.create', [
            'message' => $message,
            'website' => $website && $user->canSeeCustomer($website->customer_id) ? $website : null,
            'websites' => $this->websites($user), 'categories' => Category::with(['templates', 'suggestedTeam'])->where('is_active', true)->orderBy('code')->get(),
            'related' => $request->query('related'), 'owners' => $this->owners(),
        ] + $this->assignOptions());
    }

    public function store(Request $request, CreateTicket $command)
    {
        $result = $command->run($request->user(), $request->all(), $this->key($request));

        return $this->done($request, $result, route('tickets.show', $result['ticket_code']), 201);
    }

    public function show(Request $request, Ticket $ticket, SlaService $sla)
    {
        $user = $request->user();
        abort_unless($ticket->isVisibleTo($user), 404);
        if ($request->expectsJson()) {
            return response()->json($this->summary($ticket->load(['website.domains', 'team', 'assignee', 'customer'])) + ['version' => $ticket->version, 'description' => $ticket->description, 'actions' => array_keys(TicketCommandBus::available($user, $ticket))]);
        }
        $ticket->load(['customer', 'website.domains', 'website.services', 'contact', 'category', 'service', 'team', 'assignee', 'supportOwner', 'reviewer', 'creator', 'tags', 'links',
            'items.checklist.doer', 'items.testRuns.tester', 'items.approvals', 'openWaiting', 'currentAssignment', 'approvals.item', 'changes.performer', 'handoffs.reviewer', 'participants.user',
            'relationsOut.target', 'relationsIn.source', 'attachments.uploader', 'workLogs.user', 'workLogs.item', 'cycles', 'assignments.team', 'assignments.assignee', 'slaTargets', 'waitingPeriods']);
        foreach ($ticket->slaTargets->whereIn('state', ['running', 'paused']) as $target) {
            $sla->refresh($target);
        }

        return view('tickets.show', [
            'ticket' => $ticket,
            'actions' => TicketCommandBus::available($user, $ticket),
            'timeline' => $this->timeline($ticket),
            'slaRows' => $ticket->slaTargets->sortBy(['cycle_no', 'type'])->map(fn ($t) => ['target' => $t] + $sla->progress($t)),
            'closeChecks' => $ticket->status->value === 'RESOLVED' ? CloseChecklist::for($ticket) : [],
            'runningTimer' => WorkLog::with('ticket')->where('user_id', $user->id)->whereNull('ended_at')->whereNull('voided_at')->first(),
            'unhandled' => $ticket->unhandledMessages()->get(),
            'staleAssignment' => $request->query('assignment') && (int) $request->query('assignment') !== $ticket->currentAssignment?->id,
            'websiteHistory' => Ticket::visibleTo($user)->where('website_id', $ticket->website_id)->whereKeyNot($ticket->id)->latest('id')->limit(5)->get(['id', 'code', 'subject', 'status']),
            'testers' => User::active()->withPermission('tickets.test')->orderBy('name')->get(['id', 'name']),
            'people' => $this->people(), 'owners' => $this->owners(), 'categories' => Category::where('is_active', true)->orWhere('id', $ticket->category_id)->orderBy('code')->get(),
        ] + $this->assignOptions());
    }

    public function update(Request $request, Ticket $ticket, TicketCommandBus $bus)
    {
        return $this->done($request, $bus->run('update', $request->user(), $this->visible($request, $ticket), $request->all(), $this->key($request)));
    }

    public function assign(Request $request, Ticket $ticket, TicketCommandBus $bus)
    {
        return $this->done($request, $bus->run('assign', $request->user(), $this->visible($request, $ticket), $request->all(), $this->key($request)), null, 201);
    }

    public function run(Request $request, Ticket $ticket, string $action, TicketCommandBus $bus)
    {
        $this->visible($request, $ticket);
        abort_unless(isset(TicketCommandBus::ACTIONS[$action]), 404);
        $result = $bus->run($action, $request->user(), $ticket, $request->all(), $this->key($request));
        // Trả lại hoặc bàn giao có thể làm người thao tác mất quyền xem.
        $lost = ! $ticket->fresh()->isVisibleTo($request->user());

        return $this->done($request, $result, $lost ? route('my-work') : null);
    }

    private function visible(Request $request, Ticket $ticket): Ticket
    {
        abort_unless($ticket->isVisibleTo($request->user()), 404);

        return $ticket;
    }

    private function summary(Ticket $t): array
    {
        return [
            'code' => $t->code, 'subject' => $t->subject, 'website' => $t->website->domain, 'customer' => $t->customer->name, 'priority' => $t->priority, 'is_urgent' => $t->is_urgent,
            'status' => $t->status->value, 'team' => $t->team?->name, 'assignee' => $t->assignee?->name, 'next_action' => $t->next_action, 'next_action_at' => $t->next_action_at?->toIso8601String(),
        ];
    }

    /** Dòng thời gian gộp thư, ghi chú và sự kiện. Thư đi, thư đến đã có thẻ riêng nên bỏ sự kiện trùng nội dung. */
    private function timeline(Ticket $ticket): Collection
    {
        $events = $ticket->events()->with('actor')->get()->reject(fn ($e) => in_array($e->type, ['mail_received', 'mail_queued'], true))
            ->map(fn ($e) => ['at' => $e->created_at, 'kind' => 'event', 'cycle' => $e->cycle_no, 'data' => $e, 'order' => $e->id]);
        $messages = $ticket->messages()->with(['creator', 'attachments', 'ownFiles'])->where('state', '<>', 'draft')->get()
            ->map(fn (Message $m) => ['at' => $m->sent_at ?? $m->received_at ?? $m->created_at, 'kind' => 'message', 'cycle' => $m->pivot->cycle_no, 'data' => $m, 'order' => 0]);
        $notes = $ticket->notes()->with(['user', 'attachments'])->get()
            ->map(fn ($n) => ['at' => $n->created_at, 'kind' => 'note', 'cycle' => $n->cycle_no, 'data' => $n, 'order' => 0]);

        return $events->concat($messages)->concat($notes)->sortBy([['at', 'desc'], ['order', 'desc']])->values();
    }

    private function people(): Collection
    {
        return User::active()->withPermission('tickets.view')->orderBy('name')->get(['id', 'name']);
    }

    private function owners(): Collection
    {
        return User::active()->withPermission('tickets.reply')->orderBy('name')->get(['id', 'name']);
    }

    private function customers(User $user): Collection
    {
        $ids = $user->customerIds();

        return Customer::when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get(['id', 'name']);
    }

    private function websites(User $user): Collection
    {
        $ids = $user->customerIds();

        return Website::with(['domains', 'customer.contacts', 'services', 'defaultTeam'])->whereNull('archived_at')->when($ids !== null, fn ($q) => $q->whereIn('customer_id', $ids))->get()->sortBy('domain')->values();
    }

    /** Nhóm và thành viên có thể nhận việc. */
    private function assignOptions(): array
    {
        $handlers = User::active()->withPermission('tickets.handle')->pluck('id');
        $members = DB::table('team_members')->join('users', 'users.id', '=', 'team_members.user_id')->whereIn('users.id', $handlers)->orderBy('users.name')
            ->get(['team_id', 'users.id', 'users.name', 'users.email', 'email_verified_at'])->groupBy('team_id');

        return ['teams' => Team::where('is_active', true)->orderBy('id')->get(), 'members' => $members];
    }
}
