<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Message extends BaseModel
{
    protected function casts(): array
    {
        return [
            'to' => 'array',
            'cc' => 'array',
            'guard' => 'array',
            'is_auto' => 'boolean',
            'sent_externally' => 'boolean',
            'received_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'remind_at' => 'immutable_datetime',
        ];
    }

    public function tickets(): BelongsToMany
    {
        return $this->belongsToMany(Ticket::class, 'ticket_messages')->withPivot('id', 'purpose', 'cycle_no', 'handled_at');
    }

    public function ticketLinks(): HasMany
    {
        return $this->hasMany(TicketMessage::class);
    }

    public function attachments(): BelongsToMany
    {
        return $this->belongsToMany(Attachment::class, 'message_attachments');
    }

    public function ownFiles(): HasMany
    {
        return $this->hasMany(Attachment::class, 'message_id');
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'holder_id');
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }
}
