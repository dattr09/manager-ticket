<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteDomain extends BaseModel
{
    protected function casts(): array
    {
        return [
            'released_at' => 'immutable_datetime',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    /** Chuẩn hóa tên miền để so khớp: bỏ giao thức, www, đường dẫn, đổi IDN sang ASCII. */
    public static function normalize(string $input): string
    {
        $host = mb_strtolower(trim($input));
        $host = preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $host);
        $host = preg_split('#[/?\#:]#', $host)[0];
        $host = preg_replace('/^www\./', '', rtrim($host, '.'));

        return idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $host;
    }

    public static function isValid(string $domain): bool
    {
        return (bool) preg_match('/^(?=.{4,191}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/', $domain);
    }
}
