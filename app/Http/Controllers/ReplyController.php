<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Việc dev đã xong, đang chờ Support phản hồi khách. */
class ReplyController extends Controller
{
    public function index()
    {
        $waiting = Ticket::with(['customer', 'files'])->where('status', 'dev_done')->orderBy('dev_done_at')->orderBy('id')->get();

        return view('replies.index', [
            'groups' => $waiting->groupBy('customer_id')->map(fn (Collection $tickets) => ['customer' => $tickets->first()->customer, 'tickets' => $tickets, 'message' => $this->message($tickets)]),
            'recent' => Ticket::with('customer')->where('status', 'done')->where('done_at', '>', now()->subDays(7))->latest('done_at')->limit(20)->get(),
        ]);
    }

    /** Chỉ chuyển các ý vẫn đang ở bước dev đã xong, để không ghi đè khi người khác vừa xử lý. */
    public function save(Request $request)
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer'], 'to' => ['required', 'in:done,doing'], 'reason' => ['nullable', 'string', 'max:300']]);
        $count = DB::transaction(function () use ($data) {
            $tickets = Ticket::whereIn('id', $data['ids'])->where('status', 'dev_done')->lockForUpdate()->get();
            foreach ($tickets as $ticket) {
                $ticket->moveTo($data['to']);
                $reason = trim((string) ($data['reason'] ?? ''));
                if ($data['to'] === 'doing' && $reason !== '') {
                    $ticket->support_note = trim($ticket->support_note."\n".vn(now(), 'd/m').' Trả lại: '.$reason);
                }
                $ticket->save();
                $ticket->log($data['to'] === 'done' ? 'Đã phản hồi khách' : 'Trả lại dev'.($reason !== '' ? ": $reason" : ''));
            }

            return $tickets->count();
        });
        $message = match (true) {
            $count === 0 => 'Các yêu cầu này vừa được người khác xử lý.',
            $data['to'] === 'done' => "Đã đánh dấu phản hồi khách cho $count yêu cầu.",
            default => "Đã trả lại dev $count yêu cầu.",
        };

        return $this->done($request, ['message' => $message], route('replies'));
    }

    /** Tin gợi ý để Support chép sang Zalo hoặc email rồi sửa lại theo ý mình. */
    private function message(Collection $tickets): string
    {
        $lines = $tickets->sortBy('number')->values()->map(fn (Ticket $t, int $i) => ($i + 1).'/ '.$t->title(200));

        return "Dạ, team kỹ thuật đã xử lý xong các yêu cầu sau, anh/chị kiểm tra giúp em nhé:\n\n".$lines->join("\n");
    }
}
