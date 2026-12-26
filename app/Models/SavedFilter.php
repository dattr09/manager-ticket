<?php

namespace App\Models;

class SavedFilter extends BaseModel
{
    protected function casts(): array
    {
        return [
            'filters' => 'array',
        ];
    }
}
