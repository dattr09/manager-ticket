<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Dọn ảnh của yêu cầu đã phản hồi khách hoặc đã hủy. Ảnh của yêu cầu đang mở luôn được giữ. */
class ImageCleaner
{
    public function __construct(private readonly AttachmentStore $files) {}

    /** @return array{count: int, size: int} mọi ảnh */
    public function total(): array
    {
        return $this->sum(Attachment::images());
    }

    /** @return array{count: int, size: int} ảnh của yêu cầu đã đóng, kể cả ảnh còn mới */
    public function closed(): array
    {
        return $this->sum($this->ofClosedTickets());
    }

    /** @return array{count: int, size: int} ảnh bấm dọn là xóa */
    public function ready(): array
    {
        return $this->sum($this->cleanable());
    }

    public function lastCleanedAt(): ?CarbonImmutable
    {
        return from_vn(Setting::read('images_cleaned_at'));
    }

    /** Mới cài hoặc mới cập nhật thì đếm từ lúc này, không dọn ngay. */
    public function nextAutoAt(): CarbonImmutable
    {
        if (! Setting::read('images_cycle_from')) {
            Setting::put('images_cycle_from', $this->stamp());
        }

        return from_vn(Setting::read('images_cycle_from'))->addDays(config('ticketing.attachments.image_cycle_days'));
    }

    /** @return array{count: int, size: int}|null null khi chưa tới hạn */
    public function cleanIfDue(): ?array
    {
        return $this->nextAutoAt()->isFuture() ? null : $this->clean('Tự động dọn');
    }

    /** @return array{count: int, size: int} */
    public function clean(string $by): array
    {
        $done = ['count' => 0, 'size' => 0];
        foreach ($this->cleanable()->with('ticket')->get()->groupBy('ticket_id') as $images) {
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
        Setting::put('images_cleaned_at', $this->stamp());
        Setting::put('images_cycle_from', $this->stamp());
        if ($done['count']) {
            Audit::log('images_cleaned', null, $done);
        }

        return $done;
    }

    private function cleanable(): Builder
    {
        return $this->ofClosedTickets()->where('created_at', '<=', now()->subDays(config('ticketing.attachments.image_days')));
    }

    private function ofClosedTickets(): Builder
    {
        return Attachment::images()->whereHas('ticket', fn ($q) => $q->whereNotIn('status', config('ticketing.open_statuses')));
    }

    private function sum(Builder $images): array
    {
        $row = $images->toBase()->selectRaw('COUNT(*) total, COALESCE(SUM(size), 0) bytes')->first();

        return ['count' => (int) $row->total, 'size' => (int) $row->bytes];
    }

    private function stamp(): string
    {
        return vn(now(), 'Y-m-d H:i:s');
    }
}
