<?php

namespace App\Actions\Tickets;

use App\Exceptions\BusinessException;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Idempotency;
use App\Support\SecretScrubber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Validator;

class TicketCommandBus
{
    public const ACTIONS = [
        'assign' => AssignTicket::class,
        'accept' => AcceptAssignment::class,
        'return' => ReturnAssignment::class,
        'request-transfer' => RequestTransfer::class,
        'start' => StartWork::class,
        'wait' => PutOnHold::class,
        'resume' => ResumeWork::class,
        'submit-test' => SubmitForTesting::class,
        'test-runs' => RecordTestRun::class,
        'pass-test' => PassTesting::class,
        'fail-test' => FailTesting::class,
        'rework' => SendBackToWork::class,
        'close' => CloseTicket::class,
        'reopen' => ReopenTicket::class,
        'cancel' => CancelTicket::class,
        'update' => UpdateTicket::class,
        'priority' => ChangePriority::class,
        'schedule' => RescheduleTicket::class,
        'support-owner' => HandOverSupport::class,
        'notes' => AddNote::class,
        'attachments' => AddAttachments::class,
        'links' => AddLink::class,
        'relations' => AddRelation::class,
        'waive-relation' => WaiveRelation::class,
        'participants' => SetParticipant::class,
        'items' => AddItem::class,
        'item' => UpdateItem::class,
        'withdraw-item' => WithdrawItem::class,
        'checklist' => UpdateChecklist::class,
        'approvals' => CreateApproval::class,
        'decide-approval' => DecideApproval::class,
        'changes' => RecordChange::class,
        'rollback-change' => RollBackChange::class,
        'timer' => StartTimer::class,
        'work-logs' => AddWorkLog::class,
        'handle-message' => HandleInboundMessage::class,
    ];

    public function __construct(private readonly Idempotency $idempotency) {}

    public static function make(string $key): TicketAction
    {
        return app(self::ACTIONS[$key] ?? abort(404));
    }

    /** @return array<string, string> Lệnh hợp lệ ở bước hiện tại với người dùng này, để giao diện chỉ hiện nút dùng được. */
    public static function available(User $user, Ticket $ticket): array
    {
        $result = [];
        foreach (self::ACTIONS as $key => $class) {
            $action = app($class);
            if (in_array($ticket->status, $action->from(), true) && $action->permitted($user, $ticket)) {
                $result[$key] = $action->label();
            }
        }

        return $result;
    }

    public function run(string $key, User $user, Ticket $ticket, array $input, ?string $idempotencyKey = null): array
    {
        $action = self::make($key);
        $data = Validator::make($input, $action->rules($ticket) + ['expected_version' => [$action->versioned ? 'required' : 'nullable', 'integer']])->validate();
        [$data, $masked] = SecretScrubber::scrubArray($data);

        // Khóa chỉ dùng lại được trên đúng ticket đã gửi.
        $response = $this->idempotency->run($user, "ticket.$key", $idempotencyKey, ['ticket' => $ticket->code] + $input, function () use ($action, $user, $ticket, $data) {
            $locked = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isVisibleTo($user)) {
                abort(404);
            }
            if ($action->versioned && (int) $data['expected_version'] !== $locked->version) {
                throw BusinessException::conflict('Ticket vừa được người khác cập nhật. Nội dung bạn nhập vẫn còn, hãy xem thay đổi mới nhất rồi lưu lại.', $this->recentChanges($locked));
            }
            if (! in_array($locked->status, $action->from(), true)) {
                throw BusinessException::conflict("Không thể “{$action->label()}” khi ticket ở bước “{$locked->status->label()}”.");
            }
            if (! $action->permitted($user, $locked)) {
                throw new AuthorizationException("Bạn không có quyền “{$action->label()}” trên ticket này.");
            }
            $result = $action->handle($locked, $user, $data);
            if ($action->versioned) {
                $locked->version++;
            }
            $locked->save();

            return ['ticket_code' => $locked->code, 'version' => $locked->version, 'status' => $locked->status->value] + $result;
        });
        if ($masked) {
            $response['warning'] = "Đã che $masked đoạn nghi chứa mật khẩu hoặc mã bí mật. Nếu khách gửi bí mật thật, hãy phối hợp đổi ngay.";
        }

        return $response;
    }

    private function recentChanges(Ticket $ticket): array
    {
        return $ticket->events()->with('actor')->latest('id')->limit(3)->get()
            ->map(fn ($e) => vn($e->created_at, 'H:i d/m').' · '.($e->actor?->name ?? 'Hệ thống').' · '.$e->summary)->all();
    }
}
