<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChecklistItem extends BaseModel
{
    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'done_at' => 'immutable_datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(TicketItem::class, 'ticket_item_id');
    }

    public function doer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    public function isSettled(): bool
    {
        return $this->done_at !== null || ($this->na_reason && $this->na_approved_by);
    }
}
