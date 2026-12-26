<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OutboxEntry extends BaseModel
{
    protected $table = 'outbox';

    protected function casts(): array
    {
        return [
            'available_at' => 'immutable_datetime',
            'locked_at' => 'immutable_datetime',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    public function mailAttempts(): HasMany
    {
        return $this->hasMany(MailAttempt::class, 'outbox_id');
    }
}
