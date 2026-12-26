<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestRun extends BaseModel
{
    protected function casts(): array
    {
        return [
            'tested_at' => 'immutable_datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(TicketItem::class, 'ticket_item_id');
    }

    public function tester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tested_by');
    }
}
