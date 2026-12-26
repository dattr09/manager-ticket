<?php

namespace App\Models;

class Tag extends BaseModel
{
    /** @return list<string> Nhãn đã chuẩn hóa, không trùng. */
    public static function parse(?string $input): array
    {
        return collect(explode(',', (string) $input))
            ->map(fn ($name) => mb_substr(mb_strtolower(preg_replace('/\s+/u', ' ', trim($name))), 0, 60))
            ->filter()->unique()->values()->all();
    }
}
