<?php

namespace App\Jobs;

use App\Services\Mail\MailDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Thử lại do bảng outbox quyết định, không do hàng đợi, để không phát lại thư chưa rõ kết quả. */
class DeliverMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public readonly int $outboxId) {}

    public function handle(MailDelivery $delivery): void
    {
        $delivery->deliver($this->outboxId);
    }
}
