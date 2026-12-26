<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;

class SetParticipant extends TicketAction
{
    public bool $versioned = false;

    public function label(): string
    {
        return 'Người phối hợp';
    }

    public function from(): array
    {
        return [...TicketStatus::working(), TicketStatus::Resolved];
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.assign');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'can_work' => ['boolean'],
            'expires_at' => ['nullable', 'date'],
            'remove' => ['boolean'],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $person = User::find($data['user_id']);
        if (! empty($data['remove'])) {
            $ticket->participants()->where('user_id', $person->id)->delete();
            $this->log($ticket, $actor, 'participant', "Bỏ quyền phối hợp của {$person->name}");

            return ['message' => 'Đã bỏ quyền phối hợp.'];
        }
        if (! $person->is_active) {
            $this->fail('Tài khoản này đã ngừng hoạt động.');
        }
        $ticket->participants()->updateOrCreate(['user_id' => $person->id], ['can_work' => ! empty($data['can_work']), 'expires_at' => from_vn($data['expires_at'] ?? null), 'granted_by' => $actor->id]);
        $this->log($ticket, $actor, 'participant', "Cấp quyền cho {$person->name} ".(! empty($data['can_work']) ? 'phối hợp' : 'theo dõi'));
        $this->notifier->send([$person->id], 'participant', "Bạn được thêm vào {$ticket->code}", $ticket->subject, $ticket, null, null, $actor->id);

        return ['message' => "Đã thêm {$person->name}."];
    }
}
