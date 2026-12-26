<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->dateTime('email_verified_at', 6)->nullable();
            $t->string('password');
            $t->boolean('is_active')->default(true);
            $t->boolean('all_customers')->default(false)->comment('Được xem mọi khách hàng');
            $t->boolean('must_change_password')->default(false);
            $t->text('mfa_secret')->nullable();
            $t->dateTime('mfa_confirmed_at', 6)->nullable();
            $t->unsignedBigInteger('mfa_last_step')->nullable();
            $t->text('mfa_recovery_codes')->nullable();
            $t->dateTime('last_login_at', 6)->nullable();
            $t->rememberToken();
            $t->timestamps(6);
        });

        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });

        Schema::create('user_roles', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('role', 30);
            $t->primary(['user_id', 'role']);
        });

        Schema::create('role_permissions', function (Blueprint $t) {
            $t->string('role', 30);
            $t->string('permission', 60);
            $t->primary(['role', 'permission']);
        });

        Schema::create('teams', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name');
            $t->string('description', 500)->nullable();
            $t->foreignId('default_assignee_id')->nullable()->constrained('users');
            $t->boolean('is_active')->default(true);
            $t->timestamps(6);
        });

        Schema::create('team_members', function (Blueprint $t) {
            $t->foreignId('team_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->boolean('is_lead')->default(false);
            $t->primary(['team_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['team_members', 'teams', 'role_permissions', 'user_roles', 'sessions', 'password_reset_tokens', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
