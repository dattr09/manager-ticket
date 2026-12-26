<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Danh mục dùng cho mọi môi trường. Dữ liệu mẫu chạy riêng bằng --class=DemoSeeder. */
    public function run(): void
    {
        $this->call(CatalogSeeder::class);
    }
}
