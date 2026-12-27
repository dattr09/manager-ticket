<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Một khách hoặc một website. Mỗi khách có một phiếu gồm nhiều ý, dev mở bằng link và mã 6 số chung. */
class Customer extends BaseModel
{
    protected $attributes = ['is_active' => true];

    protected $hidden = ['accounts'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'accounts' => 'encrypted'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $customer) {
            if (! $customer->share_token) {
                $customer->renewShare();
            }
        });
    }

    /** Đặt link mới. Link cũ ngừng hoạt động ngay. */
    public function renewShare(): void
    {
        $this->share_token = Str::random(32);
    }

    public function shareUrl(): string
    {
        return route('dev.show', $this->share_token);
    }

    /** Tìm đúng tên, phân biệt dấu tiếng Việt nhưng không phân biệt hoa thường. */
    public static function named(string $name): ?self
    {
        $key = mb_strtolower(trim($name));

        return static::where('name', trim($name))->get()->first(fn (self $c) => mb_strtolower($c->name) === $key);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(Renewal::class);
    }
}
