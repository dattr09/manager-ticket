<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends BaseModel
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function suggestedTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'suggested_team_id');
    }

    public function templates(): HasMany
    {
        return $this->hasMany(ChecklistTemplate::class);
    }

    public function currentTemplate(): ?ChecklistTemplate
    {
        return $this->templates()->where('is_active', true)->orderByDesc('version')->first();
    }
}
