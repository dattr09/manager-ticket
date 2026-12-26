<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaitingPeriod extends BaseModel
{
    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'remind_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
