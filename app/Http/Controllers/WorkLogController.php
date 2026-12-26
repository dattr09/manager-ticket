<?php

namespace App\Http\Controllers;

use App\Actions\Tickets\TicketAction;
use App\Models\WorkLog;
use App\Support\SecretScrubber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkLogController extends Controller
{
    public function stop(Request $request, WorkLog $workLog)
    {
        abort_unless($workLog->user_id === $request->user()->id, 404);
        $data = $request->validate(['description' => ['nullable', 'string', 'max:1000']]);
        DB::transaction(function () use ($workLog, $data) {
            $locked = WorkLog::whereKey($workLog->id)->lockForUpdate()->first();
            if ($locked->ended_at === null) {
                TicketAction::stopLog($locked);
            }
            if (filled($data['description'] ?? null) && $locked->description === null) {
                $locked->update(['description' => SecretScrubber::scrub($data['description'])[0]]);
            }
        });

        return $this->done($request, ['message' => 'Đã dừng bộ đếm.']);
    }

    public function billable(Request $request, WorkLog $workLog)
    {
        abort_unless($workLog->ticket->isVisibleTo($request->user()), 404);
        abort_unless($request->user()->allows('worklogs.approve'), 403);
        abort_if($workLog->ended_at === null || $workLog->voided_at !== null, 422);
        $data = $request->validate(['minutes' => ['required', 'integer', 'min:0', 'max:'.(int) ceil($workLog->seconds / 60)]]);
        $workLog->update(['billable_seconds' => min($data['minutes'] * 60, $workLog->seconds), 'billable_approved_by' => $request->user()->id]);
        TicketAction::event($workLog->ticket, $request->user(), 'billable', "Duyệt {$data['minutes']} phút tính phí của {$workLog->user->name}", ['work_log_id' => $workLog->id]);

        return $this->done($request, ['message' => 'Đã duyệt giờ tính phí.']);
    }
}
