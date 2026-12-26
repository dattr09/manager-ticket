<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SlaTarget extends BaseModel
{
    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'started_at' => 'immutable_datetime',
            'due_at' => 'immutable_datetime',
            'met_at' => 'immutable_datetime',
            'breached_at' => 'immutable_datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
