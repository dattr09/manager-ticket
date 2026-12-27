<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Hạn bảo trì, hosting, domain hoặc SSL của một khách. */
class Renewal extends BaseModel
{
    protected $attributes = ['is_active' => true, 'remind_days' => 30];

    protected function casts(): array
    {
        return ['expires_on' => 'immutable_date:Y-m-d', 'is_active' => 'boolean', 'cycle_months' => 'integer', 'remind_days' => 'integer', 'notified_stage' => 'integer'];
    }

    protected static function booted(): void
    {
        // Đổi ngày hoặc mốc nhắc thì bắt đầu lại lượt nhắc.
        static::updating(function (self $renewal) {
            if ($renewal->isDirty(['expires_on', 'remind_days', 'is_active'])) {
                $renewal->notified_stage = null;
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function scopeTracked(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereHas('customer', fn ($q) => $q->where('is_active', true));
    }

    /** Đã vào khoảng cần nhắc hoặc đã quá hạn. */
    public function scopeDue(Builder $query): Builder
    {
        return $query->tracked()->whereRaw('DATE_SUB(expires_on, INTERVAL remind_days DAY) <= ?', [vn(now(), 'Y-m-d')]);
    }

    public function daysLeft(): int
    {
        return (int) CarbonImmutable::parse(vn(now(), 'Y-m-d'))->diffInDays(CarbonImmutable::parse($this->expires_on->format('Y-m-d')), false);
    }

    /**
     * Mốc nhắc hiện tại: số ngày của mốc gần nhất đã chạm, số âm là tuần quá hạn thứ mấy, null là chưa tới lúc nhắc.
     * Mốc chỉ giảm dần nên lịch chạy bù sau khi máy chủ dừng vẫn không bỏ sót và không gửi trùng.
     */
    public function stage(): ?int
    {
        $left = $this->daysLeft();
        if ($left > $this->remind_days) {
            return null;
        }
        if ($left < 0) {
            return -1 - intdiv(-$left - 1, 7);
        }
        $reached = array_filter([$this->remind_days, ...config('ticketing.renewal_milestones')], fn (int $m) => $left <= $m);

        return min($reached);
    }

    public function needsNotice(): bool
    {
        $stage = $this->stage();

        return $stage !== null && ($this->notified_stage === null || $stage < $this->notified_stage);
    }

    public function dueText(): string
    {
        $left = $this->daysLeft();

        return match (true) {
            $left < 0 => 'Quá hạn '.(-$left).' ngày',
            $left === 0 => 'Hết hạn hôm nay',
            default => "Còn $left ngày",
        };
    }

    public function tone(): string
    {
        $left = $this->daysLeft();

        return $left < 0 || $left <= min(7, $this->remind_days) ? 'bad' : ($left <= $this->remind_days ? 'wait' : 'done');
    }

    /** Ngày gợi ý khi bấm Gia hạn. */
    public function nextDate(): ?string
    {
        return $this->cycle_months ? $this->expires_on->addMonthsNoOverflow($this->cycle_months)->format('Y-m-d') : null;
    }
}
