<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Danh bạ, dịch vụ, lịch làm việc và chính sách SLA. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_calendars', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('timezone', 64)->default('Asia/Ho_Chi_Minh');
            $t->boolean('is_24x7')->default(false);
            $t->json('weekly_hours')->comment('{"1":[["08:30","12:00"],["13:00","17:00"]],...} theo ISO, 1 là thứ Hai');
            $t->boolean('is_active')->default(true);
            $t->timestamps(6);
        });

        Schema::create('calendar_exceptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('calendar_id')->constrained('business_calendars');
            $t->date('date');
            $t->string('name');
            $t->json('hours')->nullable()->comment('Trống là nghỉ cả ngày');
            $t->timestamps(6);
            $t->unique(['calendar_id', 'date']);
        });

        Schema::create('sla_policies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->unsignedInteger('version')->default(1);
            $t->foreignId('calendar_id')->constrained('business_calendars');
            $t->json('targets')->comment('{"P1":{"first_response":3600,"resolution":14400,"eta":null},...} tính bằng giây');
            $t->json('pause_reasons')->comment('{"first_response":[],"resolution":["CUSTOMER",...]}');
            $t->boolean('restart_on_reopen')->default(true);
            $t->boolean('is_default')->default(false)->comment('Chính sách nội bộ đã duyệt, dùng khi dịch vụ và khách không có');
            $t->boolean('is_active')->default(true);
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->dateTime('approved_at', 6)->nullable();
            $t->timestamps(6);
            $t->unique(['name', 'version']);
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name');
            $t->text('notes')->nullable();
            $t->foreignId('support_owner_id')->nullable()->constrained('users');
            $t->foreignId('sla_policy_id')->nullable()->constrained('sla_policies');
            $t->boolean('is_active')->default(true);
            $t->timestamps(6);
        });

        Schema::create('customer_access', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('customer_id')->constrained();
            $t->dateTime('expires_at', 6)->nullable();
            $t->foreignId('granted_by')->nullable()->constrained('users');
            $t->timestamps(6);
            $t->unique(['user_id', 'customer_id']);
        });

        Schema::create('contacts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained();
            $t->string('name')->nullable();
            $t->string('salutation', 60)->nullable()->comment('Cách xưng hô đã xác minh');
            $t->string('email');
            $t->string('phone', 40)->nullable();
            $t->boolean('is_technical')->default(false);
            $t->boolean('is_billing_approver')->default(false);
            $t->boolean('is_partner')->default(false)->comment('Hosting, IT ngoài, nhà cung cấp');
            $t->dateTime('verified_at', 6)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps(6);
            $t->unique(['customer_id', 'email']);
            $t->unique(['id', 'customer_id']);
            $t->index('email');
        });

        Schema::create('websites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained();
            $t->string('name');
            $t->string('platform', 60)->nullable();
            $t->string('languages')->nullable();
            $t->string('production_url', 500)->nullable();
            $t->string('staging_url', 500)->nullable();
            $t->string('developer')->nullable();
            $t->string('dns_provider')->nullable();
            $t->string('hosting_provider')->nullable();
            $t->string('server')->nullable();
            $t->foreignId('default_team_id')->nullable()->constrained('teams');
            $t->date('last_checked_on')->nullable();
            $t->string('verification_source', 500)->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('previous_website_id')->nullable()->constrained('websites');
            $t->dateTime('archived_at', 6)->nullable()->comment('Hồ sơ chủ cũ sau khi chuyển quyền sở hữu');
            $t->timestamps(6);
            $t->unique(['id', 'customer_id']);
        });

        Schema::create('website_domains', function (Blueprint $t) {
            $t->id();
            $t->foreignId('website_id')->constrained();
            $t->string('domain', 191);
            $t->string('kind', 20)->default('alias')->comment('primary, alias, staging');
            $t->dateTime('released_at', 6)->nullable();
            $t->string('active_domain', 191)->nullable()->storedAs('CASE WHEN released_at IS NULL THEN domain ELSE NULL END');
            $t->timestamps(6);
            $t->unique('active_domain');
            $t->index('domain');
        });

        Schema::create('website_snapshots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('website_id')->constrained();
            $t->date('checked_on');
            $t->text('versions');
            $t->string('source', 500);
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps(6);
        });

        Schema::create('access_grants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('website_id')->constrained();
            $t->string('kind', 30)->comment('CMS, FTP, HOSTING, RDP, DNS');
            $t->string('scope', 500);
            $t->string('granted_by_party')->nullable();
            $t->string('vault_reference')->nullable()->comment('Mã tham chiếu kho bí mật, không lưu mật khẩu');
            $t->date('expires_on')->nullable();
            $t->dateTime('revoked_at', 6)->nullable();
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps(6);
        });

        Schema::create('services', function (Blueprint $t) {
            $t->id();
            $t->foreignId('website_id')->constrained();
            $t->string('kind', 30)->comment('warranty, maintenance, hosting, domain, ssl, other');
            $t->string('contract_ref')->nullable();
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->text('scope')->nullable();
            $t->text('exclusions')->nullable();
            $t->string('approver')->nullable();
            $t->foreignId('sla_policy_id')->nullable()->constrained('sla_policies');
            $t->boolean('is_active')->default(true);
            $t->timestamps(6);
            $t->index('ends_on');
        });

        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->string('code', 10)->unique();
            $t->string('name');
            $t->string('form_kind', 20)->default('general')->comment('bug, ui, paid, general');
            $t->foreignId('suggested_team_id')->nullable()->constrained('teams');
            $t->boolean('is_active')->default(true);
            $t->timestamps(6);
        });

        Schema::create('checklist_templates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->constrained();
            $t->unsignedInteger('version')->default(1);
            $t->json('steps');
            $t->text('evidence')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps(6);
            $t->unique(['category_id', 'version']);
        });

        Schema::create('tags', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60)->unique();
            $t->timestamps(6);
        });

        Schema::create('email_templates', function (Blueprint $t) {
            $t->id();
            $t->string('code', 10);
            $t->unsignedInteger('version')->default(1);
            $t->string('name');
            $t->string('kind', 30);
            $t->text('body');
            $t->boolean('is_active')->default(true);
            $t->timestamps(6);
            $t->unique(['code', 'version']);
        });
    }

    public function down(): void
    {
        foreach (['email_templates', 'tags', 'checklist_templates', 'categories', 'services', 'access_grants', 'website_snapshots', 'website_domains', 'websites', 'contacts', 'customer_access', 'customers', 'sla_policies', 'calendar_exceptions', 'business_calendars'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
