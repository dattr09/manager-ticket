<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Dữ liệu ghi vào model luôn đi qua lớp nghiệp vụ hoặc $request->validate(),
 * không có chỗ nào gán thẳng toàn bộ request, nên không cần danh sách fillable.
 */
abstract class BaseModel extends Model
{
    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.u';
}
