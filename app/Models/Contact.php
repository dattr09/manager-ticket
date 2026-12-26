<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Contact extends BaseModel
{
    protected function casts(): array
    {
        return [
            'is_technical' => 'boolean',
            'is_billing_approver' => 'boolean',
            'is_partner' => 'boolean',
            'is_active' => 'boolean',
            'verified_at' => 'immutable_datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
