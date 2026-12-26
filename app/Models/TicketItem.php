<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TicketItem extends BaseModel
{
    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'requires_approval' => 'boolean',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function checklist(): HasMany
    {
        return $this->hasMany(ChecklistItem::class);
    }

    public function testRuns(): HasMany
    {
        return $this->hasMany(TestRun::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** Lần kiểm gần nhất trên đúng bản sửa hiện tại. Kết quả của bản cũ không còn hiệu lực. */
    public function currentRun(): ?TestRun
    {
        return $this->testRuns->where('item_revision', $this->revision)->sortByDesc('id')->first();
    }

    /** Đạt khi lần kiểm mới nhất của bản hiện tại là đạt, đúng môi trường đã cam kết. */
    public function isVerified(string $environment): bool
    {
        $run = $this->currentRun();

        return $run && $run->result === 'pass' && ($environment === 'unknown' || $run->environment === $environment);
    }
}
