<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AttachmentStore;
use App\Services\Notifier;
use App\Services\Sla\SlaService;
use Illuminate\Validation\Rule;

class AddAttachments extends TicketAction
{
    public bool $versioned = false;

    public function __construct(SlaService $sla, Notifier $notifier, private readonly AttachmentStore $files)
    {
        parent::__construct($sla, $notifier);
    }

    public function label(): string
    {
        return 'Tải tệp';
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
            'files' => ['required', 'array', 'min:1', 'max:'.config('ticketing.attachments.max_files')],
            'files.*' => ['file', 'max:'.config('ticketing.attachments.max_kb')],
            'scope' => ['required', Rule::in(['internal', 'customer', 'partner'])],
        ];
    }

    public function handle(Ticket $ticket, User $actor, array $data): array
    {
        if ($data['scope'] !== 'internal' && ! $actor->allows('tickets.reply')) {
            $this->fail('Chỉ Support được đánh dấu tệp là gửi ra ngoài.');
        }
        $names = [];
        foreach ($data['files'] as $file) {
            $names[] = $this->files->store($file, $actor, ['ticket_id' => $ticket->id, 'scope' => $data['scope']])->original_name;
        }
        $this->log($ticket, $actor, 'attached', 'Tải lên '.implode(', ', $names));

        return ['message' => 'Đã tải lên '.count($names).' tệp.'];
    }
}
