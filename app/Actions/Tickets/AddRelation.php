<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Exceptions\BusinessException;
use App\Models\Ticket;
use App\Models\TicketRelation;
use App\Models\User;
use Illuminate\Validation\Rule;

class AddRelation extends TicketAction
{
    public bool $versioned = false;

    public function label(): string
    {
        return 'Liên kết ticket';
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
            'related_code' => ['required', 'string', 'max:24'],
            'type' => ['required', Rule::in(['related', 'blocks', 'blocked_by'])],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $other = Ticket::visibleTo($actor)->where('code', trim($data['related_code']))->first() ?? $this->fail('Không tìm thấy ticket cần liên kết.');
        [$source, $target, $type] = $data['type'] === 'blocked_by' ? [$other, $ticket, 'blocks'] : [$ticket, $other, $data['type']];
        self::link($source, $target, $type, $actor);
        $text = $type === 'blocks' ? "{$source->code} phải xong trước {$target->code}" : "{$source->code} liên quan {$target->code}";
        $this->log($ticket, $actor, 'relation', $text);
        $this->log($other, $actor, 'relation', $text);

        return ['message' => 'Đã liên kết.'];
    }

    /** Cấm liên kết chính nó, chéo khách và vòng phụ thuộc. */
    public static function link(Ticket $source, Ticket $target, string $type, User $actor): TicketRelation
    {
        if ($source->id === $target->id) {
            throw new BusinessException('Không thể liên kết ticket với chính nó.');
        }
        if ($source->customer_id !== $target->customer_id) {
            throw new BusinessException('Chỉ liên kết ticket của cùng một khách.');
        }
        if ($type !== 'related') {
            $seen = [];
            $queue = [$target->id];
            while ($queue) {
                $id = array_shift($queue);
                if ($id === $source->id) {
                    throw new BusinessException('Liên kết này tạo thành vòng phụ thuộc.');
                }
                if (! isset($seen[$id])) {
                    $seen[$id] = true;
                    array_push($queue, ...TicketRelation::where('source_ticket_id', $id)->where('type', $type)->pluck('target_ticket_id'));
                }
            }
        }

        return TicketRelation::firstOrCreate(['source_ticket_id' => $source->id, 'target_ticket_id' => $target->id, 'type' => $type], ['created_by' => $actor->id]);
    }
}
