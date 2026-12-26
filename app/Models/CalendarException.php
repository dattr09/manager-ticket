<?php

namespace App\Models;

class CalendarException extends BaseModel
{
    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'hours' => 'array',
        ];
    }
}
