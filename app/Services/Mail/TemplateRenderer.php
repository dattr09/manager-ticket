<?php

namespace App\Services\Mail;

use App\Models\EmailTemplate;
use App\Models\Ticket;

class TemplateRenderer
{
    public function template(string $code): ?EmailTemplate
    {
        return EmailTemplate::where('code', $code)->where('is_active', true)->orderByDesc('version')->first();
    }

    /** Điền các biến đã biết. Biến chưa có dữ liệu giữ nguyên dạng {{ten}} để người soạn điền, thư còn biến không gửi được. */
    public function render(string $body, array $variables): string
    {
        return preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/', fn ($m) => filled($variables[$m[1]] ?? null) ? (string) $variables[$m[1]] : $m[0], $body);
    }

    /** @return list<string> */
    public static function unfilled(string $text): array
    {
        preg_match_all('/\{\{\s*([^{}]+?)\s*\}\}/u', $text, $matches);

        return array_values(array_unique($matches[1]));
    }

    public function ticketVariables(Ticket $ticket): array
    {
        $contact = $ticket->contact;
        $environment = $ticket->environment === 'unknown' ? null : label('environments', $ticket->environment);

        return [
            'ticket_code' => $ticket->code,
            'subject' => $ticket->subject,
            'xung_ho' => $contact?->verified_at && $contact->salutation ? $contact->salutation : 'anh/chị',
            'tom_tat' => $ticket->subject,
            'domain' => $ticket->website->domain,
            'moi_truong' => $environment,
            'hen_cap_nhat' => $ticket->next_action_at?->isFuture() ? vn($ticket->next_action_at) : null,
        ];
    }

    public static function subject(Ticket $ticket, ?string $replyTo = null): string
    {
        // Trả lời trong luồng cũ thì giữ tiêu đề gốc, không lặp tiền tố và mã.
        if ($replyTo) {
            return preg_match('/^\s*re\s*:/i', $replyTo) ? $replyTo : "Re: $replyTo";
        }

        return '['.config('ticketing.brand')."] - [{$ticket->code}] {$ticket->subject}";
    }
}
