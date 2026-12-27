<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bản đầy đủ trước đây có cấu trúc khác hẳn và chưa có dữ liệu thật. Không tự xóa, để người cài quyết định.
        if (Schema::hasTable('ticket_cycles')) {
            throw new RuntimeException('Cơ sở dữ liệu đang ở cấu trúc của bản cũ. Nếu không cần giữ dữ liệu, hãy chạy: php artisan migrate:fresh');
        }

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email', 191)->unique();
            $t->string('password');
            $t->boolean('is_admin')->default(false);
            $t->boolean('is_active')->default(true);
            $t->boolean('must_change_password')->default(false);
            $t->text('mfa_secret')->nullable();
            $t->dateTime('mfa_confirmed_at')->nullable();
            $t->unsignedBigInteger('mfa_last_step')->nullable();
            $t->text('mfa_recovery_codes')->nullable();
            $t->dateTime('last_login_at')->nullable();
            $t->rememberToken();
            $t->dateTimes();
        });

        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email', 191)->primary();
            $t->string('token');
            $t->dateTime('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id', 191)->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });

        Schema::create('cache', function (Blueprint $t) {
            $t->string('key', 191)->primary();
            $t->mediumText('value');
            $t->bigInteger('expiration')->index();
        });

        Schema::create('cache_locks', function (Blueprint $t) {
            $t->string('key', 191)->primary();
            $t->string('owner');
            $t->bigInteger('expiration')->index();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 60)->primary();
            $t->text('value')->nullable();
        });

        Schema::create('dev_groups', function (Blueprint $t) {
            $t->id();
            $t->string('code', 5)->unique()->comment('Chữ cái đứng đầu mục trong tin gửi dev');
            $t->string('name', 100);
            $t->boolean('is_active')->default(true);
            $t->dateTimes();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 191)->index();
            $t->string('website_url', 500)->nullable();
            $t->string('contact_name')->nullable();
            $t->string('phone', 60)->nullable();
            $t->string('email')->nullable();
            $t->text('notes')->nullable();
            $t->text('accounts')->nullable()->comment('Mã hóa bằng APP_KEY');
            $t->string('share_token', 64)->unique();
            $t->boolean('is_active')->default(true);
            $t->dateTimes();
        });

        Schema::create('tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained();
            $t->unsignedInteger('number')->comment('Số ý trong phiếu của khách');
            $t->text('content');
            $t->string('source', 20);
            $t->date('received_on');
            $t->date('deadline')->nullable();
            $t->string('error_url', 1000)->nullable();
            $t->foreignId('dev_group_id')->nullable()->constrained('dev_groups');
            $t->string('assignee', 100)->nullable();
            $t->string('effort', 60)->nullable();
            $t->text('dev_note')->nullable();
            $t->text('support_note')->nullable()->comment('Mã hóa bằng APP_KEY');
            $t->string('report_note', 150)->nullable();
            $t->string('status', 20)->default('new');
            $t->dateTime('sent_at')->nullable();
            $t->dateTime('dev_done_at')->nullable();
            $t->string('dev_done_by', 100)->nullable()->comment('Tên dev tự ghi khi bấm Done, mã mở link là mã chung');
            $t->dateTime('done_at')->nullable()->comment('Lúc Support báo đã phản hồi khách');
            $t->foreignId('created_by')->constrained('users');
            $t->dateTimes();
            $t->unique(['customer_id', 'number']);
            $t->index(['status', 'deadline']);
        });

        Schema::create('ticket_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('body', 500);
            $t->dateTime('created_at');
        });

        Schema::create('attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->string('original_name');
            $t->string('storage_key');
            $t->string('mime', 100);
            $t->unsignedBigInteger('size');
            $t->char('sha256', 64);
            $t->foreignId('uploaded_by')->constrained('users');
            $t->dateTimes();
        });

        Schema::create('renewals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained();
            $t->string('kind', 20);
            $t->string('label')->nullable()->comment('Tên miền, gói hosting, nhà cung cấp');
            $t->date('expires_on');
            $t->unsignedSmallInteger('cycle_months')->nullable();
            $t->unsignedSmallInteger('remind_days')->default(30);
            $t->string('note', 500)->nullable();
            $t->boolean('is_active')->default(true);
            $t->smallInteger('notified_stage')->nullable()->comment('Mốc nhắc gần nhất đã gửi thư');
            $t->dateTimes();
            $t->index(['is_active', 'expires_on']);
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('action', 60);
            $t->string('subject_type', 40)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->json('data')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('request_id', 40)->nullable();
            $t->dateTime('created_at');
            $t->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'renewals', 'attachments', 'ticket_logs', 'tickets', 'customers', 'dev_groups', 'settings', 'cache_locks', 'cache', 'sessions', 'password_reset_tokens', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
