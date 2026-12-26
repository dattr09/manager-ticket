<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Website extends BaseModel
{
    protected function casts(): array
    {
        return [
            'last_checked_on' => 'immutable_date',
            'archived_at' => 'immutable_datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(WebsiteDomain::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(WebsiteSnapshot::class);
    }

    public function accessGrants(): HasMany
    {
        return $this->hasMany(AccessGrant::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function defaultTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'default_team_id');
    }

    public function getDomainAttribute(): string
    {
        // Hồ sơ lưu trữ không còn tên miền đang dùng, hiển thị tên miền cũ.
        $domains = $this->domains->whereNull('released_at')->whenEmpty(fn () => $this->domains);

        return $domains->firstWhere('kind', 'primary')?->domain ?? $domains->first()?->domain ?? $this->name;
    }
}
