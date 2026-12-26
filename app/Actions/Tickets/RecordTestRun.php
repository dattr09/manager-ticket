<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\TestRun;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Validation\Rule;

class RecordTestRun extends TicketAction
{
    public bool $versioned = false;

    public function label(): string
    {
        return 'Ghi kết quả kiểm';
    }

    public function from(): array
    {
        return [TicketStatus::Testing];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->id === $ticket->reviewer_id && $user->allows('tickets.test');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'item_id' => ['required', 'integer', Rule::exists('ticket_items', 'id')->where('ticket_id', $ticket->id)],
            'environment' => ['required', Rule::in(['production', 'staging'])],
            'device' => ['nullable', 'string', 'max:255'],
            'steps' => ['nullable', 'string', 'max:5000'],
            'expected' => ['nullable', 'string', 'max:5000'],
            'actual' => ['required', 'string', 'max:5000'],
            'result' => ['required', Rule::in(['pass', 'fail', 'blocked'])],
            'evidence' => ['required', 'string', 'max:5000'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $item = $ticket->items()->findOrFail($data['item_id']);
        if (! in_array($item->status, ['testing', 'passed', 'failed'], true)) {
            $this->fail("Mục {$item->position} chưa được chuyển kiểm thử.");
        }
        $run = TestRun::create([
            'ticket_id' => $ticket->id,
            'ticket_item_id' => $item->id,
            'cycle_no' => $ticket->cycle_no,
            'item_revision' => $item->revision,
            'build_ref' => $ticket->handoffs()->latest('id')->value('build_ref'),
            'tested_by' => $actor->id,
            'tested_at' => now(),
        ] + array_diff_key($data, array_flip(['item_id', 'expected_version'])));
        $onTarget = $ticket->environment === 'unknown' || $data['environment'] === $ticket->environment;
        $item->update(['status' => match (true) {
            $data['result'] === 'fail' => 'failed',
            $data['result'] === 'pass' && $onTarget => 'passed',
            default => 'testing',
        }]);
        $names = ['pass' => 'Đạt', 'fail' => 'Chưa đạt', 'blocked' => 'Bị chặn'];
        $this->log($ticket, $actor, 'test_run', "Mục {$item->position} · {$names[$data['result']]} trên {$data['environment']}: {$data['actual']}", ['test_run_id' => $run->id, 'result' => $data['result']]);

        return ['message' => 'Đã lưu kết quả kiểm.'.($data['result'] === 'pass' && ! $onTarget ? " Cần kiểm lại trên {$ticket->environment} trước khi xác nhận đạt." : '')];
    }
}
