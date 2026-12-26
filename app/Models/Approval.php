<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Approval extends BaseModel
{
    protected function casts(): array
    {
        return [
            'decided_at' => 'immutable_datetime',
            'amount' => 'decimal:2',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(TicketItem::class, 'ticket_item_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
