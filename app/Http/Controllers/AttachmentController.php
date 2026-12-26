<?php

namespace App\Http\Controllers;

use App\Actions\Tickets\TicketAction;
use App\Models\Attachment;
use App\Services\AttachmentStore;
use App\Services\Audit;
use App\Services\Mail\InboundMail;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AttachmentController extends Controller
{
    public function download(Request $request, Attachment $attachment, AttachmentStore $store, InboundMail $inbound)
    {
        $user = $request->user();
        $visible = $attachment->ticket ? $attachment->ticket->isVisibleTo($user)
            : ($attachment->message_id && $inbound->visibleTo($user)->whereKey($attachment->message_id)->exists());
        abort_unless($visible, 404);
        abort_unless($attachment->scan_state === 'clean', 403, 'Tệp chưa kiểm tra xong hoặc bị chặn.');
        Audit::log('attachment_downloaded', $attachment, ['ticket' => $attachment->ticket?->code]);

        return response()->download($store->path($attachment), $attachment->original_name, ['Content-Type' => $attachment->mime, 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }

    /** Duyệt phạm vi chia sẻ của tệp. */
    public function scope(Request $request, Attachment $attachment)
    {
        abort_unless($attachment->ticket?->isVisibleTo($request->user()), 404);
        abort_unless($request->user()->allows('tickets.reply'), 403);
        $data = $request->validate(['scope' => ['required', Rule::in(['internal', 'customer', 'partner'])]]);
        $attachment->update($data);
        $names = ['internal' => 'chỉ nội bộ', 'customer' => 'gửi khách được', 'partner' => 'gửi đối tác được'];
        TicketAction::event($attachment->ticket, $request->user(), 'attachment_scope', "Tệp {$attachment->original_name}: {$names[$data['scope']]}");

        return $this->done($request, ['message' => 'Đã đổi phạm vi tệp.']);
    }
}
