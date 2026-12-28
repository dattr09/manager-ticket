<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketLog extends AppendOnlyModel
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /** Không có tài khoản: máy chủ tự dọn ảnh, hoặc dev bấm qua link trước khi dev có tài khoản riêng. */
    public function author(): string
    {
        return $this->user?->name ?? (str_starts_with($this->body, 'Tự động') ? 'Hệ thống' : 'Dev, qua link');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
