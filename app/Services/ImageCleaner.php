<?php

namespace App\Services;

use App\Models\Attachment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Dọn ảnh của yêu cầu đã phản hồi khách hoặc đã hủy. Ảnh của yêu cầu đang mở luôn được giữ. */
class ImageCleaner
{
    public function __construct(private readonly AttachmentStore $files) {}

    /** @return array{count: int, size: int} */
    public function usage(?int $olderThanDays = null): array
    {
        $row = ($olderThanDays === null ? Attachment::images() : $this->cleanable($olderThanDays))->toBase()->selectRaw('COUNT(*) total, COALESCE(SUM(size), 0) bytes')->first();

        return ['count' => (int) $row->total, 'size' => (int) $row->bytes];
    }

    /** @return array{count: int, size: int} */
    public function clean(int $olderThanDays, string $by): array
    {
        $done = ['count' => 0, 'size' => 0];
        foreach ($this->cleanable($olderThanDays)->with('ticket')->get()->groupBy('ticket_id') as $images) {
            $ticket = $images->first()->ticket;
            DB::transaction(function () use ($images, $ticket, $by, &$done) {
                // Yêu cầu vừa được mở lại thì giữ ảnh.
                if ($ticket->newQuery()->whereKey($ticket->id)->lockForUpdate()->first()->isOpen()) {
                    return;
                }
                foreach ($images as $image) {
                    $this->files->delete($image);
                }
                $ticket->log("$by {$images->count()} ảnh");
                $done['count'] += $images->count();
                $done['size'] += $images->sum('size');
            });
        }
        if ($done['count']) {
            Audit::log('images_cleaned', null, $done + ['older_than_days' => $olderThanDays]);
        }

        return $done;
    }

    private function cleanable(int $olderThanDays): Builder
    {
        return Attachment::images()->where('created_at', '<=', now()->subDays($olderThanDays))
            ->whereHas('ticket', fn ($q) => $q->whereNotIn('status', config('ticketing.open_statuses')));
    }
}
