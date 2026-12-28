<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Services\DevReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Tổng hợp yêu cầu thành một tin để dán vào nhóm chat với dev. */
class DevReportController extends Controller
{
    public function index(DevReport $report)
    {
        $tickets = $report->tickets();

        return view('dev.report', ['groups' => $tickets->groupBy(fn (Ticket $t) => $report->heading($t)), 'text' => $report->text($tickets)]);
    }

    public function text(Request $request, DevReport $report)
    {
        return response()->json(['text' => $report->text($report->tickets()->whereIn('id', $this->ids($request))->values())]);
    }

    public function sent(Request $request, DevReport $report)
    {
        $ids = $this->ids($request);
        $count = DB::transaction(function () use ($ids) {
            $tickets = Ticket::whereIn('id', $ids)->where('status', 'new')->lockForUpdate()->get();
            foreach ($tickets as $ticket) {
                $ticket->moveTo('sent');
                $ticket->save();
                $ticket->log('Trạng thái: Mới → Đã gửi dev');
            }

            return $tickets->count();
        });

        return $this->done($request, ['message' => $count ? "Đã chuyển $count yêu cầu sang Đã gửi dev." : 'Không có yêu cầu mới nào trong các mục đang chọn.'], route('report'));
    }

    /** @return list<int> */
    private function ids(Request $request): array
    {
        return $request->validate(['ids' => ['nullable', 'array', 'max:2000'], 'ids.*' => ['integer']])['ids'] ?? [];
    }
}
