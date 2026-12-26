<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Exceptions\BusinessException;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Service;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Website;
use App\Rules\SafeUrl;
use App\Services\AttachmentStore;
use App\Services\Idempotency;
use App\Services\Mail\InboundMail;
use App\Services\Notifier;
use App\Services\Sla\SlaService;
use App\Support\SecretScrubber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Tạo ticket từ 11 trường gốc và các trường bổ sung. “Tạo và giao” vẫn ghi hai sự kiện riêng. */
class CreateTicket
{
    public function __construct(
        private readonly Idempotency $idempotency,
        private readonly SlaService $sla,
        private readonly AttachmentStore $files,
        private readonly InboundMail $inbound,
        private readonly Notifier $notifier,
    ) {}

    public static function suggestPriority(string $impact, string $urgency): string
    {
        return config("ticketing.priority_matrix.$impact.$urgency");
    }

    public function rules(array $input): array
    {
        $fromEmail = ($input['source'] ?? '') === 'email';

        return [
            'message_id' => ['nullable', 'integer', 'exists:messages,id'],
            'website_id' => ['required', 'integer', Rule::exists('websites', 'id')->whereNull('archived_at')],
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'environment' => ['required', Rule::in(array_keys(config('ticketing.environments')))],
            'contact_id' => ['nullable', 'integer'],
            'source' => ['required', Rule::in(array_keys(config('ticketing.sources')))],
            'legacy_ref' => ['nullable', 'required_if:source,legacy', 'string', 'max:191', 'unique:tickets,legacy_ref'],
            'sender_name' => ['nullable', 'string', 'max:255'],
            'sender_email' => [$fromEmail ? 'required' : 'nullable', 'email:rfc', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:50000'],
            'details' => ['nullable', 'array'],
            'details.*' => ['nullable', 'string', 'max:5000'],
            'received_at' => ['required', 'date'],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            'impact' => ['required', Rule::in(array_keys(config('ticketing.impacts')))],
            'urgency' => ['required', Rule::in(array_keys(config('ticketing.urgencies')))],
            'priority' => ['required', Rule::in(array_keys(config('ticketing.priorities')))],
            'priority_reason' => ['nullable', 'string', 'max:500'],
            'is_urgent' => ['boolean'],
            'urgent_reason' => ['nullable', 'required_if_accepted:is_urgent', 'string', 'max:500'],
            'scope_status' => ['required', Rule::in(array_keys(config('ticketing.scope_statuses')))],
            'service_id' => ['nullable', 'integer'],
            'requested_due_at' => ['nullable', 'date', 'after:received_at'],
            'committed_due_at' => ['nullable', 'date', 'after:received_at'],
            'next_action' => ['required', 'string', 'max:500'],
            'next_action_at' => ['required', 'date'],
            'tags' => ['nullable', 'string', 'max:1000'],
            'links' => ['nullable', 'array', 'max:20'],
            'links.*.label' => ['nullable', 'required_with:links.*.url', 'string', 'max:120'],
            'links.*.url' => ['nullable', 'required_with:links.*.label', 'string', 'max:1000', new SafeUrl],
            'items' => ['nullable', 'array', 'max:100'],
            'items.*.title' => ['nullable', 'string', 'max:500'],
            'items.*.source_no' => ['nullable', 'string', 'max:30'],
            'items.*.acceptance_criteria' => ['nullable', 'string', 'max:5000'],
            'files' => ['nullable', 'array', 'max:'.config('ticketing.attachments.max_files')],
            'files.*' => ['file', 'max:'.config('ticketing.attachments.max_kb')],
            'support_owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'related_code' => ['nullable', 'string', 'max:24'],
            'blocks_related' => ['boolean'],
            'assign_now' => ['boolean'],
            'assign' => ['nullable', 'array'],
        ];
    }

    public function run(User $actor, array $input, ?string $key): array
    {
        abort_unless($actor->allows('tickets.create'), 403);
        $input['links'] = array_values(array_filter($input['links'] ?? [], fn ($l) => filled($l['url'] ?? null) || filled($l['label'] ?? null)));
        $data = Validator::make($input, $this->rules($input))->validate();
        [$data, $masked] = SecretScrubber::scrubArray($data);
        $response = $this->idempotency->run($actor, 'ticket.create', $key, $input, fn () => $this->create($actor, $data));
        if ($masked) {
            $response['warning'] = "Đã che $masked đoạn nghi chứa mật khẩu hoặc mã bí mật.";
        }

        return $response;
    }

    private function create(User $actor, array $data): array
    {
        $website = Website::findOrFail($data['website_id']);
        if ($website->customer_id !== (int) $data['customer_id']) {
            throw new BusinessException('Website không thuộc khách đã chọn.');
        }
        if (! $actor->canSeeCustomer($website->customer_id)) {
            abort(404);
        }
        $receivedAt = from_vn($data['received_at']);
        if ($receivedAt->isFuture()) {
            throw new BusinessException('Giờ nhận không được ở tương lai.');
        }
        $contact = ! empty($data['contact_id']) ? Contact::where('customer_id', $website->customer_id)->find($data['contact_id'])
            : Contact::where('customer_id', $website->customer_id)->where('email', $data['sender_email'] ?? '')->first();
        if (! empty($data['contact_id']) && ! $contact) {
            throw new BusinessException('Liên hệ không thuộc khách đã chọn.');
        }
        $service = null;
        if (! empty($data['service_id']) && ! ($service = Service::where('website_id', $website->id)->find($data['service_id']))) {
            throw new BusinessException('Dịch vụ không thuộc website đã chọn.');
        }
        $owner = User::find($data['support_owner_id'] ?? $actor->id);
        if (! $owner->is_active || ! $owner->allows('tickets.reply') || ! $owner->canSeeCustomer($website->customer_id)) {
            throw new BusinessException('Đầu mối phải là Support đang hoạt động và được cấp quyền trên khách này.');
        }
        if ($data['priority'] !== self::suggestPriority($data['impact'], $data['urgency']) && blank($data['priority_reason'] ?? null)) {
            throw new BusinessException('Mức ưu tiên khác gợi ý, hãy ghi lý do.');
        }
        $message = null;
        if (! empty($data['message_id'])) {
            $message = $this->inbound->visibleTo($actor)->lockForUpdate()->findOrFail($data['message_id']);
        }

        $category = Category::findOrFail($data['category_id']);
        $urgent = ! empty($data['is_urgent']);
        $legacy = $data['source'] === 'legacy';
        $ticket = Ticket::create([
            'code' => $this->nextCode(),
            'version' => 1,
            'cycle_no' => 1,
            'status' => TicketStatus::New,
            'customer_id' => $website->customer_id,
            'website_id' => $website->id,
            'contact_id' => $contact?->id,
            'legacy_ref' => $legacy ? $data['legacy_ref'] : null,
            'received_at' => $receivedAt,
            'created_by' => $actor->id,
            'support_owner_id' => $owner->id,
            'service_id' => $service?->id,
            'is_urgent' => $urgent,
            'urgent_reason' => $urgent ? $data['urgent_reason'] : null,
            'urgent_by' => $urgent ? $actor->id : null,
            'urgent_at' => $urgent ? now() : null,
            'details' => array_filter(array_intersect_key($data['details'] ?? [], config("ticketing.detail_forms.{$category->form_kind}"))) ?: null,
            'requested_due_at' => from_vn($data['requested_due_at'] ?? null),
            'committed_due_at' => from_vn($data['committed_due_at'] ?? null),
            'next_action_at' => from_vn($data['next_action_at']),
        ] + array_intersect_key($data, array_flip(['environment', 'source', 'sender_name', 'sender_email', 'subject', 'description', 'category_id', 'priority', 'impact', 'urgency', 'priority_reason', 'scope_status', 'next_action'])));

        $ticket->cycles()->create(['cycle_no' => 1, 'open_reason' => 'Tạo mới', 'opened_at' => $receivedAt, 'opened_by' => $actor->id]);
        $this->createItems($ticket, $category, $data['items'] ?? []);
        $ticket->tags()->sync(collect(Tag::parse($data['tags'] ?? ''))->map(fn ($name) => Tag::firstOrCreate(['name' => $name])->id));
        foreach ($data['links'] ?? [] as $link) {
            $ticket->links()->create($link + ['created_by' => $actor->id]);
        }
        foreach ($data['files'] ?? [] as $file) {
            $this->files->store($file, $actor, ['ticket_id' => $ticket->id]);
        }
        TicketAction::event($ticket, $actor, 'created', 'Tạo ticket từ '.mb_strtolower(label('sources', $ticket->source)).($legacy ? " (mã cũ {$ticket->legacy_ref})" : ''), ['received_at' => vn($receivedAt), 'priority' => $ticket->priority]);
        if ($message) {
            $this->inbound->link($message, $ticket, 'original', $actor, true);
        }
        if (! empty($data['related_code'])) {
            $other = Ticket::visibleTo($actor)->where('code', trim($data['related_code']))->first() ?? throw new BusinessException('Không tìm thấy ticket đầu mối để liên kết.');
            ! empty($data['blocks_related']) ? AddRelation::link($ticket, $other, 'blocks', $actor) : AddRelation::link($other, $ticket, 'related', $actor);
        }
        // Việc tồn nhập lại không tạo mốc SLA giả hay nhắc hồi tố.
        if (! $legacy) {
            $this->sla->open($ticket, $receivedAt);
        }
        if ($ticket->is_urgent || $ticket->priority === 'P1') {
            $this->notifier->send($this->notifier->leadIds($ticket), 'urgent', "[KHẨN] {$ticket->code} · {$ticket->subject}", $ticket->urgent_reason ?? 'Ưu tiên P1', $ticket, null, "urgent-new:{$ticket->id}", $actor->id);
        }

        $result = ['ticket_code' => $ticket->code, 'version' => $ticket->version, 'status' => $ticket->status->value, 'message' => "Đã tạo {$ticket->code}."];
        if (! empty($data['assign_now'])) {
            $assigned = app(TicketCommandBus::class)->run('assign', $actor, $ticket, ($data['assign'] ?? []) + ['expected_version' => $ticket->version, 'is_urgent' => $urgent, 'urgent_reason' => $ticket->urgent_reason]);
            $result = ['message' => "Đã tạo {$ticket->code}. {$assigned['message']}"] + $assigned;
        }

        return $result;
    }

    /** Mã theo tháng giờ Việt Nam. Khóa dòng bộ đếm nên hai lệnh đồng thời không trùng số. */
    private function nextCode(): string
    {
        $period = vn(now(), 'Ym');
        // Một câu lệnh lấy thẳng khóa ghi. Tách thành chèn rồi khóa sẽ deadlock khi nhiều người tạo cùng lúc.
        DB::statement('INSERT INTO ticket_sequences (period, last_no) VALUES (?, 1) ON DUPLICATE KEY UPDATE last_no = last_no + 1', [$period]);
        $next = DB::table('ticket_sequences')->where('period', $period)->value('last_no');

        return sprintf('%s-%s-%06d', config('ticketing.code_prefix'), $period, $next);
    }

    private function createItems(Ticket $ticket, Category $category, array $items): void
    {
        $template = $category->currentTemplate();
        $items = array_values(array_filter($items, fn ($i) => filled($i['title'] ?? null)));
        if (! $items) {
            $items = [['title' => $ticket->subject]];
        }
        foreach ($items as $index => $row) {
            $row['acceptance_criteria'] = ($row['acceptance_criteria'] ?? null) ?: $template?->evidence;
            $item = AddItem::create($ticket, $row);
            // Chép mẫu vào ticket để sửa mẫu sau này không đổi hồ sơ cũ.
            if ($index === 0) {
                foreach ($template?->steps ?? [] as $step) {
                    $item->checklist()->create(['ticket_id' => $ticket->id, 'label' => $step]);
                }
            }
        }
    }
}
