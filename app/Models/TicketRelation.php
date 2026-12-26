<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketRelation extends BaseModel
{
    public function source(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'source_ticket_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'target_ticket_id');
    }
}
