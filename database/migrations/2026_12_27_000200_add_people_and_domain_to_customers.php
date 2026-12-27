<?php

use App\Models\Customer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->string('domain', 191)->nullable()->index()->after('website_url')->comment('Tên miền rút từ website_url, dùng để nhận ra khách từ link');
            $t->string('pm', 100)->nullable()->after('email');
            $t->string('account_manager', 100)->nullable()->after('pm');
            $t->string('devs', 500)->nullable()->after('account_manager')->comment('Dev của dự án, cách nhau bằng dấu phẩy, người đầu là người làm mặc định');
        });
        foreach (DB::table('customers')->whereNotNull('website_url')->get(['id', 'website_url']) as $row) {
            DB::table('customers')->where('id', $row->id)->update(['domain' => Customer::domainOf($row->website_url)]);
        }
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->dropIndex(['domain']);
            $t->dropColumn(['domain', 'pm', 'account_manager', 'devs']);
        });
    }
};
