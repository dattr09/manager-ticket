<?php

namespace App\Models;

use LogicException;

/** Lịch sử và nhật ký chỉ được thêm, không sửa, không xóa qua ứng dụng. */
abstract class AppendOnlyModel extends BaseModel
{
    protected static function booted(): void
    {
        $deny = fn () => throw new LogicException('Lịch sử và nhật ký không được sửa hoặc xóa.');
        static::updating($deny);
        static::deleting($deny);
    }
}
