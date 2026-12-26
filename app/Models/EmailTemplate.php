<?php

namespace App\Models;

class EmailTemplate extends BaseModel
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
