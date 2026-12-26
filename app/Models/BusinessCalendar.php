<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class BusinessCalendar extends BaseModel
{
    protected function casts(): array
    {
        return [
            'is_24x7' => 'boolean',
            'weekly_hours' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function exceptions(): HasMany
    {
        return $this->hasMany(CalendarException::class, 'calendar_id');
    }
}
