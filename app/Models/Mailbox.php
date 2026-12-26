<?php

namespace App\Models;

class Mailbox extends BaseModel
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
