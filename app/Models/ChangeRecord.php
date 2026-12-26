<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChangeRecord extends BaseModel
{
    protected function casts(): array
    {
        return [
            'deployed_at' => 'immutable_datetime',
            'rolled_back_at' => 'immutable_datetime',
            'item_ids' => 'array',
        ];
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
