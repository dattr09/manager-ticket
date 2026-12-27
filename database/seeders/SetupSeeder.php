<?php

namespace Database\Seeders;

use App\Models\DevGroup;
use Illuminate\Database\Seeder;

/** Các mảng dev theo tin tổng hợp team Support đang gửi. Chạy lại không tạo trùng. */
class SetupSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['A' => 'Nâng Cấp Triển Khai', 'D' => 'Wordpress - Laravel', 'E' => 'FE .NET', 'F' => 'BE .NET'] as $code => $name) {
            DevGroup::firstOrCreate(['code' => $code], ['name' => $name]);
        }
    }
}
