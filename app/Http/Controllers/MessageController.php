<?php

namespace App\Http\Controllers;

use App\Models\EmailTemplate;
use App\Models\MailAttempt;
use App\Models\Message;
use App\Models\Ticket;
use App\Services\Mail\Composer;
use App\Services\Mail\OutboundMail;
use App\Services\Mail\TemplateRenderer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MessageController extends Controller
{
    public function __construct(private readonly Composer $composer, private readonly OutboundMail $outbound) {}

    public function create(Request $request, Ticket $ticket, TemplateRenderer $renderer)
    {
        $this->authorizeReply($request, $ticket);
        $draft = $request->integer('draft') ? $this->draft($ticket, $request->integer('draft')) : null;
        $replyTo = $ticket->messages()->where('direction', 'in')->latest('received_at')->find($request->integer('reply') ?: null) ?? $ticket->messages()->where('direction', 'in')->latest('received_at')->first();
        $variables = $renderer->ticketVariables($ticket);
        $templates = EmailTemplate::where('is_active', true)->where('kind', '<>', 'assignment')->orderBy('code')->orderByDesc('version')->get()->unique('code')
            ->map(fn ($t) => ['code' => $t->code, 'name' => $t->name, 'kind' => $t->kind, 'body' => $renderer->render($t->body, $variables)])->values();

        return view('messages.create', [
            'ticket' => $ticket->load(['customer.contacts', 'website.domains', 'attachments', 'contact']), 'draft' => $draft, 'templates' => $templates, 'replyTo' => $replyTo,
            'kind' => $request->query('kind', $ticket->status->value === 'READY_TO_REPLY' ? 'result' : 'ack'),
            'subject' => TemplateRenderer::subject($ticket, $replyTo?->subject), 'newSubject' => TemplateRenderer::subject($ticket),
            'extraCodes' => $draft ? $draft->tickets->where('id', '<>', $ticket->id)->pluck('code')->join(', ') : '',
        ]);
    }

    public function preview(Request $request, Ticket $ticket)
    {
        $this->authorizeReply($request, $ticket);
        $data = $request->validate([
            'draft_id' => ['nullable', 'integer'],
            'kind' => ['required', Rule::in(array_keys(config('ticketing.outbound_kinds')))],
            'to' => ['required', 'string', 'max:2000'],
            'cc' => ['nullable', 'string', 'max:2000'],
            'subject' => ['required', 'string', 'max:500', 'not_regex:/[\r\n]/'],
            'body' => ['required', 'string', 'max:50000'],
            'reply_to_id' => ['nullable', 'integer'],
            'extra_codes' => ['nullable', 'string', 'max:500'],
            'attachment_ids' => ['nullable', 'array', 'max:10'],
            'attachment_ids.*' => ['integer'],
        ]);
        $draft = $this->composer->saveDraft($request->user(), $ticket, $data, ! empty($data['draft_id']) ? $this->draft($ticket, $data['draft_id']) : null);
        if ($request->expectsJson() && ! $request->hasHeader('X-Form')) {
            return response()->json(['message_id' => $draft->id, 'draft_stamp' => Composer::stamp($draft)] + $this->composer->review($draft), 201);
        }

        return $this->go($request, route('messages.show', [$ticket, $draft]));
    }

    public function show(Request $request, Ticket $ticket, Message $message)
    {
        abort_unless($ticket->isVisibleTo($request->user()) && $message->direction === 'out' && $message->tickets()->whereKey($ticket->id)->exists(), 404);
        $isDraft = $message->state === 'draft';
        abort_if($isDraft && ! $request->user()->allows('tickets.reply'), 404);

        return view('messages.show', [
            'ticket' => $ticket, 'message' => $message->load(['attachments', 'tickets', 'creator']), 'review' => $isDraft ? $this->composer->review($message) : null,
            'stamp' => $isDraft ? Composer::stamp($message) : null, 'attempts' => MailAttempt::where('message_id', $message->id)->latest('id')->get(),
        ]);
    }

    public function send(Request $request, Ticket $ticket)
    {
        $this->authorizeReply($request, $ticket);
        $data = $request->validate([
            'message_id' => ['required', 'integer'],
            'draft_stamp' => ['required', 'string', 'size:64'],
            'confirmed' => ['accepted'],
            'accept_warnings' => ['nullable', 'boolean'],
            'external' => ['nullable', 'boolean'],
            'sent_at' => ['nullable', 'required_if_accepted:external', 'date'],
            'evidence' => ['nullable', 'required_if_accepted:external', 'string', 'max:2000'],
        ]);
        $result = $this->composer->send($request->user(), $ticket, $this->draft($ticket, $data['message_id'], false), $data, $this->key($request));

        return $this->done($request, $result, route('tickets.show', $ticket));
    }

    /** Đối chiếu và xử lý thư lỗi. */
    public function manage(Request $request, Ticket $ticket, Message $message)
    {
        $this->authorizeReply($request, $ticket);
        abort_unless($message->direction === 'out' && $message->tickets()->whereKey($ticket->id)->exists(), 404);
        $data = $request->validate([
            'operation' => ['required', Rule::in(['retry', 'confirm_sent', 'bounced', 'cancel', 'redraft'])],
            'evidence' => ['nullable', 'required_unless:operation,retry,redraft', 'string', 'max:2000'],
            'sent_at' => ['nullable', 'required_if:operation,confirm_sent', 'date'],
        ]);
        if ($data['operation'] === 'redraft') {
            // Sửa người nhận hoặc nội dung thư lỗi bằng một bản nháp mới, giữ bản cũ làm bằng chứng.
            $copy = $this->composer->saveDraft($request->user(), $ticket, [
                'kind' => $message->kind, 'to' => implode(',', $message->to ?? []), 'cc' => implode(',', $message->cc ?? []), 'subject' => $message->subject, 'body' => $message->body,
                'extra_codes' => $message->tickets->pluck('code')->join(','), 'attachment_ids' => $message->attachments->pluck('id')->all(),
            ]);
            if ($message->state === 'failed') {
                $this->composer->manage($request->user(), $message, fn ($m) => $this->outbound->cancel($m, 'Thay bằng bản soạn lại', $request->user()));
            }

            return $this->go($request, route('messages.create', [$ticket, 'draft' => $copy->id]));
        }
        $user = $request->user();
        $this->composer->manage($user, $message, fn (Message $m) => match ($data['operation']) {
            'retry' => $this->outbound->retry($m, $user, $data['evidence'] ?? null),
            'confirm_sent' => $this->outbound->confirmSent($m, $user, from_vn($data['sent_at']), $data['evidence']),
            'bounced' => $this->outbound->markBounced($m, $data['evidence'], $user),
            'cancel' => $this->outbound->cancel($m, $data['evidence'], $user),
        });

        return $this->done($request, ['message' => 'Đã cập nhật tình trạng thư.'], route('tickets.show', $ticket));
    }

    private function authorizeReply(Request $request, Ticket $ticket): void
    {
        abort_unless($ticket->isVisibleTo($request->user()), 404);
        abort_unless($request->user()->allows('tickets.reply'), 403);
    }

    private function draft(Ticket $ticket, int $id, bool $onlyDraft = true): Message
    {
        return $ticket->messages()->where('direction', 'out')->when($onlyDraft, fn ($q) => $q->where('state', 'draft'))->with('tickets')->findOrFail($id);
    }
}
