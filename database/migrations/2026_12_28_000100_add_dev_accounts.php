<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Dev có tài khoản riêng, thay cho mã 6 số dùng chung. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('is_dev')->default(false)->after('is_admin');
        });
        DB::table('settings')->where('key', 'dev_code')->delete();
    }

    public function down(): void
    {
        // Bản cũ coi mọi tài khoản là Support, nên khóa tài khoản dev trước khi bỏ cột.
        DB::table('users')->where('is_dev', true)->update(['is_active' => false]);
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('is_dev');
        });
    }
};
