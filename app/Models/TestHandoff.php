<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestHandoff extends BaseModel
{
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
