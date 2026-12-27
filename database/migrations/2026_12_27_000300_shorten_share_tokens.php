<?php

use App\Models\Customer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Đổi đuôi link 32 ký tự của bản thử đầu sang 8 ký tự. Link cũ ngừng hoạt động. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('customers')->pluck('id') as $id) {
            DB::table('customers')->where('id', $id)->update(['share_token' => Customer::newShareToken()]);
        }
    }

    public function down(): void
    {
        // Đuôi ngắn vẫn hợp lệ với mã cũ nên không cần đổi lại.
    }
};
