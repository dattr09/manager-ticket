<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Validation\Rule;

class UpdateTicket extends TicketAction
{
    public function label(): string
    {
        return 'Sửa thông tin';
    }

    public function from(): array
    {
        return [...TicketStatus::working(), TicketStatus::Resolved];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.edit');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:50000'],
            'environment' => ['required', Rule::in(array_keys(config('ticketing.environments')))],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'scope_status' => ['required', Rule::in(array_keys(config('ticketing.scope_statuses')))],
            'service_id' => ['nullable', 'integer', Rule::exists('services', 'id')->where('website_id', $ticket->website_id)],
            'contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('customer_id', $ticket->customer_id)],
            'tags' => ['nullable', 'string', 'max:1000'],
            'details' => ['nullable', 'array'],
            'details.*' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $ticket->fill(array_intersect_key($data, array_flip(['subject', 'description', 'environment', 'category_id', 'scope_status', 'service_id', 'contact_id'])));
        $ticket->details = array_filter(array_intersect_key($data['details'] ?? [], config('ticketing.detail_forms.'.$ticket->category()->value('form_kind'), []))) ?: null;
        $changed = $ticket->getDirty();
        $old = array_intersect_key($ticket->getOriginal(), $changed);
        $ticket->save();
        $ticket->tags()->sync(collect(Tag::parse($data['tags'] ?? ''))->map(fn ($name) => Tag::firstOrCreate(['name' => $name])->id));
        if ($changed) {
            $this->log($ticket, $actor, 'updated', 'Cập nhật '.collect(array_keys($changed))->map(fn ($f) => self::FIELDS[$f] ?? $f)->join(', '), ['old' => array_diff_key($old, ['description' => 1]), 'new' => array_diff_key($changed, ['description' => 1])]);
        }
        // Vừa xác định được hợp đồng: tính SLA từ mốc nhận gốc, kể cả khi đã trễ.
        if (array_key_exists('service_id', $changed) && ! $ticket->legacy_ref && ! $ticket->slaTargets()->exists()) {
            $this->sla->open($ticket->unsetRelation('service'), $ticket->received_at);
        }

        return ['message' => 'Đã lưu thông tin.'];
    }

    private const FIELDS = ['subject' => 'tiêu đề', 'description' => 'mô tả', 'environment' => 'môi trường', 'category_id' => 'loại yêu cầu', 'scope_status' => 'phạm vi', 'service_id' => 'dịch vụ', 'contact_id' => 'liên hệ', 'details' => 'thông tin bổ sung'];
}
