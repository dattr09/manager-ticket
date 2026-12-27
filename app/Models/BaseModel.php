<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Dữ liệu ghi vào model luôn đi qua $request->validate(),
 * không có chỗ nào gán thẳng toàn bộ request, nên không cần danh sách fillable.
 */
abstract class BaseModel extends Model
{
    protected $guarded = [];
}
