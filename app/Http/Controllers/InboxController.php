<?php

namespace App\Http\Controllers;

use App\Actions\Tickets\TicketCommandBus;
use App\Exceptions\BusinessException;
use App\Models\Mailbox;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Website;
use App\Rules\SafeUrl;
use App\Services\Idempotency;
use App\Services\Mail\Composer;
use App\Services\Mail\InboundMail;
use App\Services\Mail\OutboundMail;
use App\Support\SecretScrubber;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class InboxController extends Controller
{
    private const TABS = ['unprocessed' => 'Chưa xử lý', 'needs_review' => 'Cần xác minh', 'duplicate' => 'Nghi trùng', 'linked' => 'Đã liên kết', 'ignored' => 'Đã bỏ qua', 'mail_problem' => 'Lỗi gửi'];

    public function __construct(private readonly InboundMail $inbound) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'unprocessed';
        $counts = [];
        foreach (['unprocessed', 'needs_review', 'duplicate', 'mail_problem'] as $key) {
            $counts[$key] = $this->tab($user, $key)->count();
        }
        $messages = $this->tab($user, $tab)->with(['website.domains', 'customer', 'holder', 'tickets'])
            ->when($tab === 'linked' || $tab === 'mail_problem', fn ($q) => $q->latest('id'), fn ($q) => $q->orderByRaw('remind_at IS NULL')->orderBy('remind_at')->orderBy('received_at'))->paginate(30)->withQueryString();

        return view('inbox.index', compact('messages', 'tab', 'counts') + ['tabs' => self::TABS]);
    }

    public function create(Request $request)
    {
        return view('inbox.create', $this->options($request->user()));
    }

    public function store(Request $request, Idempotency $idempotency)
    {
        $data = $request->validate([
            'mailbox_id' => ['required', 'integer', Rule::exists('mailboxes', 'id')->where('is_active', true)],
            'received_at' => ['required', 'date'],
            'from_name' => ['nullable', 'string', 'max:255'],
            'from_email' => ['required', 'email:rfc', 'max:255'],
            'forwarded_by' => ['nullable', 'email:rfc', 'max:255'],
            'subject' => ['required', 'string', 'max:500'],
            'body' => ['required', 'string', 'max:200000'],
            'message_id' => ['nullable', 'string', 'max:255'],
            'in_reply_to' => ['nullable', 'string', 'max:255'],
            'references' => ['nullable', 'string', 'max:5000'],
            'source_link' => ['nullable', 'string', 'max:1000', new SafeUrl],
            'website_id' => ['nullable', 'integer', 'exists:websites,id'],
            'holder_id' => ['nullable', 'integer', 'exists:users,id'],
            'remind_at' => ['nullable', 'date'],
            'files' => ['nullable', 'array', 'max:'.config('ticketing.attachments.max_files')],
            'files.*' => ['file', 'max:'.config('ticketing.attachments.max_kb')],
        ]);
        if (from_vn($data['received_at'])->isFuture()) {
            throw new BusinessException('Giờ nhận không được ở tương lai.');
        }
        $this->checkWebsite($request->user(), $data['website_id'] ?? null);
        [$clean, $masked] = SecretScrubber::scrubArray($data);
        $clean = array_replace($clean, array_intersect_key($data, array_flip(['message_id', 'in_reply_to', 'references'])));
        $result = $idempotency->run($request->user(), 'inbox.store', $this->key($request), $request->all(), function () use ($request, $clean) {
            $message = $this->inbound->record($request->user(), $clean);

            return ['message_id' => $message->id, 'state' => $message->state, 'duplicate' => ! $message->wasRecentlyCreated,
                'message' => ! $message->wasRecentlyCreated ? 'Thư này đã được ghi nhận trước đó.' : ($message->duplicate_of_id ? 'Đã ghi nhận, nội dung giống một thư trước nên cần kiểm tra trùng.' : 'Đã ghi nhận thư.')];
        });
        if ($masked) {
            $result['warning'] = "Đã che $masked đoạn nghi chứa mật khẩu hoặc mã bí mật trong thư. Hãy phối hợp với khách đổi thông tin này.";
        }
        // Thư trùng có thể thuộc khách mà người nhập không được xem.
        abort_unless($this->inbound->visibleTo($request->user())->whereKey($result['message_id'])->exists(), 409, 'Thư này đã được người khác ghi nhận.');

        return $this->done($request, $result, route('inbox.show', $result['message_id']), 201);
    }

    public function show(Request $request, Message $message)
    {
        $message = $this->find($request, $message);
        $user = $request->user();

        return view('inbox.show', [
            'message' => $message->load(['website.domains', 'customer', 'holder', 'tickets.website.domains', 'ownFiles', 'duplicateOf.tickets', 'mailbox']),
            'suggestions' => $message->tickets->isEmpty() ? $this->inbound->suggest($message, $user) : collect(),
            'contacts' => $this->inbound->contactsFor($message, $user),
            'sentMail' => $message->is_auto ? Message::where('direction', 'out')->whereIn('state', ['sent', 'unknown'])->where('kind', '<>', 'assignment')->whereHas('tickets', fn ($t) => $t->visibleTo($user))->with('tickets')->latest('id')->limit(30)->get() : collect(),
        ] + $this->options($user));
    }

    /** Xác minh: gán website, người giữ, hẹn nhắc, hoặc bỏ qua có lý do. */
    public function update(Request $request, Message $message)
    {
        $message = $this->find($request, $message);
        $data = $request->validate([
            'website_id' => ['nullable', 'integer', 'exists:websites,id'],
            'holder_id' => ['required', 'integer', 'exists:users,id'],
            'remind_at' => ['nullable', 'required_unless:state,ignored', 'date'],
            'state' => ['required', Rule::in(['unprocessed', 'needs_review', 'ignored'])],
            'is_auto' => ['boolean'],
            'review_note' => ['nullable', 'required_if:state,ignored,needs_review', 'string', 'max:1000'],
        ]);
        if ($message->tickets()->exists()) {
            throw BusinessException::conflict('Thư đã gắn vào ticket, không đổi phân loại ở đây.');
        }
        $website = $this->checkWebsite($request->user(), $data['website_id'] ?? null);
        if ($data['state'] === 'unprocessed' && ! $website) {
            throw new BusinessException('Hãy chọn website trước khi chuyển sang chưa xử lý.');
        }
        $holder = User::active()->find($data['holder_id']);
        if (! $holder?->allows('inbox.manage')) {
            throw new BusinessException('Người giữ thư phải là Support đang hoạt động.');
        }
        $message->update([
            'website_id' => $website?->id, 'customer_id' => $website?->customer_id, 'holder_id' => $holder->id, 'state' => $data['state'], 'is_auto' => ! empty($data['is_auto']),
            'review_note' => SecretScrubber::scrub((string) ($data['review_note'] ?? ''))[0] ?: null, 'remind_at' => $data['state'] === 'ignored' ? null : from_vn($data['remind_at']),
        ]);

        return $this->done($request, ['message' => 'Đã cập nhật thư.'], $this->inbound->visibleTo($request->user())->whereKey($message->id)->exists() ? null : route('inbox.index'));
    }

    public function link(Request $request, Message $message, Idempotency $idempotency)
    {
        $message = $this->find($request, $message);
        $data = $request->validate([
            'ticket_code' => ['required', 'string', 'max:24'],
            'purpose' => ['required', Rule::in(array_diff(array_keys(config('ticketing.inbound_purposes')), ['original']))],
            'sender_confirmed' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        $result = $idempotency->run($user, 'inbox.link', $this->key($request), $data + ['id' => $message->id], function () use ($user, $message, $data) {
            $ticket = Ticket::visibleTo($user)->where('code', trim($data['ticket_code']))->lockForUpdate()->first() ?? throw new BusinessException('Không tìm thấy ticket.');
            $this->inbound->link($message, $ticket, $data['purpose'], $user, ! empty($data['sender_confirmed']));

            return ['ticket_code' => $ticket->code, 'message' => "Đã gắn thư vào {$ticket->code}."];
        });

        return $this->done($request, $result, route('tickets.show', $result['ticket_code']));
    }

    /** Thư báo lỗi cập nhật tình trạng thư đã gửi, không sinh ticket mới. */
    public function bounce(Request $request, Message $message, Composer $composer, OutboundMail $outbound)
    {
        $message = $this->find($request, $message);
        $data = $request->validate(['sent_message_id' => ['required', 'integer', 'exists:messages,id']]);
        $sent = Message::findOrFail($data['sent_message_id']);
        abort_unless($request->user()->allows('tickets.reply'), 403);
        abort_unless($sent->direction === 'out' && $sent->tickets()->visibleTo($request->user())->exists(), 404);
        $composer->manage($request->user(), $sent, function (Message $m) use ($outbound, $message, $request) {
            $outbound->markBounced($m, "Theo thư báo lỗi: {$message->subject}", $request->user());
            foreach ($m->tickets as $ticket) {
                $this->inbound->link($message, $ticket, 'auto', $request->user(), true);
            }
        });

        return $this->done($request, ['message' => 'Đã đánh dấu thư bị trả lại.'], route('tickets.show', $sent->tickets->first()));
    }

    private function tab(User $user, string $tab)
    {
        if ($tab === 'mail_problem') {
            return Message::where('direction', 'out')->whereIn('state', ['failed', 'unknown', 'bounced'])->whereHas('tickets', fn ($q) => $q->visibleTo($user));
        }
        $query = $this->inbound->visibleTo($user)->where('direction', 'in');

        return match ($tab) {
            'duplicate' => $query->whereNotNull('duplicate_of_id')->whereIn('state', ['unprocessed', 'needs_review']),
            'needs_review' => $query->where('state', 'needs_review')->whereNull('duplicate_of_id'),
            default => $query->where('state', $tab),
        };
    }

    private function find(Request $request, Message $message): Message
    {
        return $this->inbound->visibleTo($request->user())->where('direction', 'in')->findOrFail($message->id);
    }

    private function checkWebsite(User $user, ?int $id): ?Website
    {
        if (! $id) {
            return null;
        }
        $website = Website::whereNull('archived_at')->find($id);
        if (! $website || ! $user->canSeeCustomer($website->customer_id)) {
            throw new BusinessException('Website không hợp lệ.');
        }

        return $website;
    }

    /** @return array{mailboxes: Collection, websites: Collection, holders: Collection} */
    private function options(User $user): array
    {
        $ids = $user->customerIds();

        return [
            'mailboxes' => Mailbox::where('is_active', true)->get(),
            'websites' => Website::with(['domains', 'customer'])->whereNull('archived_at')->when($ids !== null, fn ($q) => $q->whereIn('customer_id', $ids))->get()->sortBy('domain'),
            'holders' => User::active()->withPermission('inbox.manage')->orderBy('name')->get(['id', 'name']),
        ];
    }
}
