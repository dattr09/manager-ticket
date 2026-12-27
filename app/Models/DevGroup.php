<?php

namespace App\Models;

/** Mảng dev, là các mục A, D, E, F trong tin tổng hợp. */
class DevGroup extends BaseModel
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return array<int, string> */
    public static function options(?int $keep = null): array
    {
        return static::where('is_active', true)->when($keep, fn ($q) => $q->orWhere('id', $keep))->orderBy('code')->get()
            ->mapWithKeys(fn (self $g) => [$g->id => "{$g->code}. {$g->name}"])->all();
    }
}
