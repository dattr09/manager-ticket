<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Ticket;

/** Điều kiện đóng ở mục 5.3, dùng chung cho nút Đóng và khung kiểm tra trên giao diện. */
class CloseChecklist
{
    /** @return list<object{label: string, ok: bool}> */
    public static function for(Ticket $ticket): array
    {
        $blockers = $ticket->relationsIn()->where('type', 'blocks')->whereNull('waived_by')->with('source')->get()
            ->filter(fn ($r) => ! in_array($r->source->status, [TicketStatus::Resolved, TicketStatus::Closed, TicketStatus::Cancelled], true));
        $resultSent = $ticket->messages()->wherePivot('purpose', 'result')->wherePivot('cycle_no', $ticket->cycle_no)->where('state', 'sent')->exists();

        return array_map(fn ($row) => (object) ['label' => $row[0], 'ok' => $row[1]], [
            ['Mọi hạng mục bắt buộc đã đạt trên bản sửa gần nhất hoặc được duyệt rút', self::unverifiedItems($ticket) === []],
            ['Ticket phải xong trước đã giải quyết hoặc được miễn trừ'.($blockers->isNotEmpty() ? ' ('.$blockers->map(fn ($r) => $r->source->code)->join(', ').')' : ''), $blockers->isEmpty()],
            ['Đã gửi kết quả của vòng này và không có thư bị trả lại', $resultSent && ! $ticket->delivery_failed],
            ['Không còn thư khách chưa xử lý', $ticket->unhandledMessages()->doesntExist()],
            ['Không còn bộ đếm giờ hoặc khoảng chờ đang mở', $ticket->workLogs()->whereNull('ended_at')->whereNull('voided_at')->doesntExist() && $ticket->openWaiting()->doesntExist()],
        ]);
    }

    /** @return list<string> */
    public static function unverifiedItems(Ticket $ticket): array
    {
        $problems = [];
        foreach ($ticket->items()->with('testRuns')->get() as $item) {
            if (! $item->is_required || $item->status === 'withdrawn' || $item->isVerified($ticket->environment)) {
                continue;
            }
            $run = $item->currentRun();
            $problems[] = "Mục {$item->position}: ".match (true) {
                ! $run => 'chưa có kết quả kiểm cho bản hiện tại',
                $run->result === 'pass' => "mới đạt trên {$run->environment}, cần kiểm trên {$ticket->environment}",
                $run->result === 'blocked' => 'bị chặn khi kiểm',
                default => 'kiểm chưa đạt',
            };
        }

        return $problems;
    }
}
