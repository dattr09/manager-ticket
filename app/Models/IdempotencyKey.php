<?php

namespace App\Models;

class IdempotencyKey extends BaseModel
{
    protected function casts(): array
    {
        return [
            'response' => 'array',
        ];
    }
}
