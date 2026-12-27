<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Một ý trong phiếu yêu cầu của khách. */
class Ticket extends BaseModel
{
    protected $attributes = ['status' => 'new'];

    protected function casts(): array
    {
        return [
            'received_on' => 'immutable_date:Y-m-d',
            'deadline' => 'immutable_date:Y-m-d',
            'sent_at' => 'immutable_datetime',
            'dev_done_at' => 'immutable_datetime',
            'done_at' => 'immutable_datetime',
            'support_note' => 'encrypted',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(DevGroup::class, 'dev_group_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(TicketLog::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', config('ticketing.open_statuses'));
    }

    public function isOpen(): bool
    {
        return in_array($this->status, config('ticketing.open_statuses'), true);
    }

    public function isLate(): bool
    {
        return $this->isOpen() && $this->deadline && $this->deadline->format('Y-m-d') < vn(now(), 'Y-m-d');
    }

    /** Đổi trạng thái và ghi mốc thời gian đi kèm. Người gọi tự lưu. */
    public function moveTo(string $status): void
    {
        $this->status = $status;
        if ($status !== 'new' && $status !== 'cancelled') {
            $this->sent_at ??= now();
        }
        if (in_array($status, config('ticketing.report_statuses'), true)) {
            $this->dev_done_at = $this->dev_done_by = null;
        } elseif ($status !== 'cancelled') {
            $this->dev_done_at ??= now();
        }
        $this->done_at = $status === 'done' ? ($this->done_at ?? now()) : null;
    }

    /** Dev còn bấm Done được. */
    public function isWithDev(): bool
    {
        return in_array($this->status, config('ticketing.report_statuses'), true);
    }

    public function title(int $length = 140): string
    {
        return Str::limit((string) Str::of($this->content)->trim()->squish(), $length);
    }

    public function log(string $body): void
    {
        $this->logs()->create(['user_id' => auth()->id(), 'body' => Str::limit($body, 490), 'created_at' => now()]);
    }
}
