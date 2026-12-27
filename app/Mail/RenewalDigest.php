<?php

namespace App\Mail;

use App\Models\Renewal;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

class RenewalDigest extends Mailable
{
    /** @param Collection<int, Renewal> $renewals */
    public function __construct(public Collection $renewals) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[Nhắc hạn] '.$this->renewals->count().' mục bảo trì, hosting, domain, SSL cần xử lý');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.renewals');
    }
}
