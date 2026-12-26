<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SlaPolicy extends BaseModel
{
    protected function casts(): array
    {
        return [
            'targets' => 'array',
            'pause_reasons' => 'array',
            'restart_on_reopen' => 'boolean',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'approved_at' => 'immutable_datetime',
        ];
    }

    public function calendar(): BelongsTo
    {
        return $this->belongsTo(BusinessCalendar::class, 'calendar_id');
    }
}
