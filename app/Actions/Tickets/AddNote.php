<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\InternalNote;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AttachmentStore;
use App\Services\Notifier;
use App\Services\Sla\SlaService;

class AddNote extends TicketAction
{
    public bool $versioned = false;

    public function __construct(SlaService $sla, Notifier $notifier, private readonly AttachmentStore $files)
    {
        parent::__construct($sla, $notifier);
    }

    public function label(): string
    {
        return 'Ghi chú nội bộ';
    }

    public function from(): array
    {
        return TicketStatus::cases();
    }

    public function permitted(User $user, Ticket $ticket): bool
    {
        return $user->allows('tickets.note');
    }

    public function rules(Ticket $ticket): array
    {
        return [
            'body' => ['required', 'string', 'max:20000'],
            'mentions' => ['nullable', 'array', 'max:10'],
            'mentions.*' => ['integer', 'exists:users,id'],
            'files' => ['nullable', 'array', 'max:'.config('ticketing.attachments.max_files')],
            'files.*' => ['file', 'max:'.config('ticketing.attachments.max_kb')],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        $allowed = User::active()->whereIn('id', $data['mentions'] ?? [])->get()->filter(fn (User $u) => $ticket->isVisibleTo($u));
        if ($allowed->count() !== count($data['mentions'] ?? [])) {
            $this->fail('Chỉ nhắc được người có quyền xem ticket này. Hãy thêm họ làm người phối hợp trước.');
        }
        $note = InternalNote::create(['ticket_id' => $ticket->id, 'cycle_no' => $ticket->cycle_no, 'user_id' => $actor->id, 'body' => $data['body'], 'mentions' => $allowed->pluck('id')->all() ?: null]);
        foreach ($data['files'] ?? [] as $file) {
            $this->files->store($file, $actor, ['ticket_id' => $ticket->id, 'note_id' => $note->id]);
        }
        $this->notifier->send($allowed->pluck('id'), 'mention', "{$actor->name} nhắc bạn trong {$ticket->code}", $data['body'], $ticket, null, "note:{$note->id}", $actor->id);

        return ['message' => 'Đã lưu ghi chú nội bộ.'];
    }
}
