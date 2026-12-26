<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketItem;
use App\Models\User;
use Illuminate\Validation\Rule;

class CreateApproval extends TicketAction
{
    public bool $versioned = false;

    public function label(): string
    {
        return 'Lập phiếu duyệt';
    }

    public function from(): array
    {
        return [...TicketStatus::working(), TicketStatus::Resolved];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('approvals.record');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'kind' => ['required', Rule::in(array_keys(config('ticketing.approval_kinds')))],
            'item_id' => ['nullable', 'integer', Rule::exists('ticket_items', 'id')->where('ticket_id', $ticket->id)],
            'root_id' => ['nullable', 'integer', Rule::exists('approvals', 'id')->where('ticket_id', $ticket->id)],
            'title' => ['required', 'string', 'max:500'],
            'scope' => ['required', 'string', 'max:5000'],
            'estimate' => ['nullable', 'string', 'max:255'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'currency' => ['nullable', 'required_with:amount', Rule::in(['VND', 'USD', 'EUR'])],
            'conditions' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $previous = null;
        $version = 1;
        if (! empty($data['root_id'])) {
            $root = $ticket->approvals()->findOrFail($data['root_id']);
            $rootId = $root->root_id ?? $root->id;
            $chain = $ticket->approvals()->where(fn ($q) => $q->whereKey($rootId)->orWhere('root_id', $rootId));
            $previous = (clone $chain)->orderByDesc('version')->first();
            $version = $previous->version + 1;
            // Đổi phạm vi hoặc chi phí thì bản đã duyệt không còn dùng cho phần thay đổi.
            (clone $chain)->update(['decision' => 'superseded']);
            $data['item_id'] = $previous->ticket_item_id;
            $data['kind'] = $previous->kind;
        }
        $approval = $ticket->approvals()->create([
            'ticket_item_id' => $data['item_id'] ?? null, 'root_id' => $previous ? ($previous->root_id ?? $previous->id) : null, 'version' => $version, 'created_by' => $actor->id,
        ] + array_intersect_key($data, array_flip(['kind', 'title', 'scope', 'estimate', 'amount', 'currency', 'conditions'])));
        if ($approval->ticket_item_id && in_array($approval->kind, ['cost', 'scope'], true)) {
            $approval->item->update(['requires_approval' => true]);
        }
        $this->log($ticket, $actor, 'approval', "Lập phiếu {$approval->title} bản {$version}", ['approval_id' => $approval->id, 'amount' => $approval->amount, 'currency' => $approval->currency]);
        if ($approval->kind !== 'cost') {
            $this->notifier->send($this->notifier->leadIds($ticket), 'approval', "{$ticket->code}: cần duyệt {$approval->title}", $approval->scope, $ticket, null, null, $actor->id);
        }

        return ['message' => "Đã lập phiếu bản $version, đang chờ quyết định."];
    }

    /** Hạng mục chỉ được duyệt khi bản mới nhất của mọi phiếu chi phí, phạm vi đều được chấp thuận. */
    public static function isApproved(TicketItem $item): bool
    {
        $live = $item->approvals->whereIn('kind', ['cost', 'scope'])->where('decision', '<>', 'superseded');

        return $live->isNotEmpty() && $live->every(fn ($a) => $a->decision === 'approved');
    }
}
