<?php

namespace App\Jobs;

use App\Models\Attachment;
use App\Services\AttachmentStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ScanAttachment implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [30, 120, 600];

    public function __construct(public readonly int $attachmentId) {}

    public function handle(AttachmentStore $store): void
    {
        $attachment = Attachment::where('scan_state', 'pending')->find($this->attachmentId);
        if ($attachment) {
            $store->scan($attachment);
        }
    }
}
