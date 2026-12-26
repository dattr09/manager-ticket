<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccessGrant extends BaseModel
{
    protected function casts(): array
    {
        return [
            'expires_on' => 'immutable_date',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
