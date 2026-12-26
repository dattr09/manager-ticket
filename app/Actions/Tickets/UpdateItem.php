<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Rules\SafeUrl;
use Illuminate\Validation\Rule;

class UpdateItem extends TicketAction
{
    public bool $versioned = false;

    public function label(): string
    {
        return 'Sửa hạng mục';
    }

    public function from(): array
    {
        return [TicketStatus::New, TicketStatus::Assigned, TicketStatus::Accepted, TicketStatus::InProgress, TicketStatus::Waiting, TicketStatus::Testing, TicketStatus::ReadyToReply, TicketStatus::Resolved];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.edit') || $user->id === $ticket->assignee_id || $user->allows('tickets.reply');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'item_id' => ['required', 'integer', Rule::exists('ticket_items', 'id')->where('ticket_id', $ticket->id)],
            'title' => ['sometimes', 'required', 'string', 'max:500'],
            'acceptance_criteria' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(['todo', 'doing', 'waiting'])],
            'note' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'requires_approval' => ['sometimes', 'boolean'],
            'client_result' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'client_url' => ['sometimes', 'nullable', 'string', 'max:1000', new SafeUrl],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $item = $ticket->items()->findOrFail($data['item_id']);
        $scope = array_intersect_key($data, array_flip(['title', 'acceptance_criteria', 'requires_approval']));
        $client = array_intersect_key($data, array_flip(['client_result', 'client_url']));
        if ($scope && ! $actor->allows('tickets.edit')) {
            $this->fail('Bạn chỉ được cập nhật tiến độ và ghi chú của hạng mục.');
        }
        if ($client && ! $actor->allows('tickets.reply')) {
            $this->fail('Kết quả gửi khách do Support duyệt.');
        }
        $item->fill($scope + $client + array_intersect_key($data, array_flip(['note'])));
        // Đổi tiêu đề hoặc tiêu chí sau khi đã kiểm thì phải kiểm lại.
        if ($item->isDirty(['title', 'acceptance_criteria']) && $item->testRuns()->where('item_revision', $item->revision)->exists()) {
            if (in_array($ticket->status, [TicketStatus::ReadyToReply, TicketStatus::Resolved], true)) {
                $this->fail('Mục này đã kiểm đạt. Hãy dùng “Trả xử lý” hoặc “Mở lại” trước khi đổi phạm vi.');
            }
            $item->fill(['revision' => $item->revision + 1, 'status' => $ticket->status === TicketStatus::Testing ? 'testing' : 'doing']);
        }
        if (isset($data['status']) && $data['status'] !== $item->status) {
            if (! in_array($item->status, ['todo', 'doing', 'waiting', 'failed'], true)) {
                $this->fail('Trạng thái của mục đang kiểm hoặc đã đạt do bước kiểm thử quyết định.');
            }
            $item->status = $data['status'];
        }
        if ($dirty = $item->getDirty()) {
            $item->save();
            $this->log($ticket, $actor, 'item', "Cập nhật mục {$item->position}".(isset($dirty['status']) ? ': '.label('item_statuses', $item->status) : ''), ['fields' => array_keys($dirty)]);
        }

        return ['message' => 'Đã cập nhật hạng mục.'];
    }
}
