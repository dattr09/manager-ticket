<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Thư, ghi chú, tệp, thông báo, hàng đợi gửi và nhật ký. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mailboxes', function (Blueprint $t) {
            $t->id();
            $t->string('address')->unique();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->timestamps(6);
        });

        Schema::create('messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mailbox_id')->nullable()->constrained();
            $t->string('direction', 3)->comment('in, out');
            $t->string('kind', 20);
            $t->string('state', 20)->comment('Thư đến: unprocessed, needs_review, linked, ignored. Thư đi: draft, queued, sending, sent, failed, unknown, bounced, cancelled');
            // So khớp mã thư phân biệt hoa thường.
            $t->string('message_id', 250)->nullable()->collation('utf8mb4_bin');
            $t->string('in_reply_to', 250)->nullable()->collation('utf8mb4_bin');
            $t->text('references')->nullable();
            $t->char('fingerprint', 64)->nullable();
            $t->foreignId('duplicate_of_id')->nullable()->constrained('messages');
            $t->string('from_name')->nullable();
            $t->string('from_email')->nullable();
            $t->string('forwarded_by')->nullable();
            $t->json('to')->nullable();
            $t->json('cc')->nullable();
            $t->string('subject', 500);
            $t->mediumText('body');
            $t->string('source_link', 1000)->nullable();
            $t->boolean('is_auto')->default(false);
            $t->foreignId('customer_id')->nullable()->constrained();
            $t->foreignId('website_id')->nullable()->constrained();
            $t->foreignId('holder_id')->nullable()->constrained('users');
            $t->dateTime('remind_at', 6)->nullable();
            $t->string('review_note', 1000)->nullable();
            $t->dateTime('received_at', 6)->nullable();
            $t->dateTime('sent_at', 6)->nullable();
            $t->boolean('sent_externally')->default(false)->comment('Đã gửi từ hộp thư, chỉ ghi nhận');
            $t->text('delivery_evidence')->nullable();
            $t->json('guard')->nullable()->comment('Điều kiện phải còn đúng khi gửi: vòng, bản sửa đã test');
            $t->string('last_error', 1000)->nullable();
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps(6);
            $t->unique(['mailbox_id', 'message_id']);
            $t->index('message_id');
            $t->index('fingerprint');
            $t->index(['direction', 'state', 'received_at']);
        });

        Schema::create('ticket_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->foreignId('message_id')->constrained();
            $t->unsignedInteger('cycle_no');
            $t->string('purpose', 20);
            $t->dateTime('handled_at', 6)->nullable()->comment('Trống với thư đến là Support chưa xử lý');
            $t->foreignId('handled_by')->nullable()->constrained('users');
            $t->timestamps(6);
            $t->unique(['ticket_id', 'message_id', 'cycle_no', 'purpose'], 'uq_ticket_message');
        });

        Schema::create('internal_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->unsignedInteger('cycle_no');
            $t->foreignId('user_id')->constrained();
            $t->text('body');
            $t->json('mentions')->nullable();
            $t->timestamps(6);
        });

        Schema::create('attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->nullable()->constrained();
            $t->foreignId('message_id')->nullable()->constrained()->comment('Tệp của thư đến');
            $t->foreignId('note_id')->nullable()->constrained('internal_notes');
            $t->string('original_name');
            $t->string('storage_key', 80)->unique();
            $t->string('mime', 120);
            $t->unsignedBigInteger('size');
            $t->char('sha256', 64);
            $t->string('scan_state', 10)->default('pending')->comment('pending, clean, blocked');
            $t->string('scan_detail', 500)->nullable();
            $t->string('scope', 20)->default('internal')->comment('internal, customer, partner');
            $t->foreignId('uploaded_by')->constrained('users');
            $t->timestamps(6);
        });

        Schema::create('message_attachments', function (Blueprint $t) {
            $t->foreignId('message_id')->constrained();
            $t->foreignId('attachment_id')->constrained();
            $t->primary(['message_id', 'attachment_id']);
        });

        Schema::create('notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('ticket_id')->nullable()->constrained();
            $t->string('type', 40);
            $t->string('title', 500);
            $t->string('body', 1000)->nullable();
            $t->string('url', 500)->nullable();
            $t->string('dedupe_key', 191)->nullable()->unique();
            $t->dateTime('read_at', 6)->nullable();
            $t->timestamps(6);
            $t->index(['user_id', 'read_at', 'id']);
        });

        Schema::create('outbox', function (Blueprint $t) {
            $t->id();
            $t->string('event_key', 191)->unique();
            $t->foreignId('message_id')->constrained();
            $t->foreignId('assignment_id')->nullable()->constrained();
            $t->string('state', 12)->default('pending')->comment('pending, processing, done, failed, unknown, cancelled');
            $t->unsignedInteger('attempts')->default(0);
            $t->dateTime('available_at', 6);
            $t->dateTime('locked_at', 6)->nullable();
            $t->string('last_error', 1000)->nullable();
            $t->timestamps(6);
            $t->index(['state', 'available_at']);
        });

        Schema::create('mail_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('outbox_id')->constrained('outbox');
            $t->foreignId('message_id')->constrained();
            $t->unsignedInteger('attempt_no');
            $t->string('result', 12)->comment('accepted, retry, failed, unknown, cancelled');
            $t->string('response_code', 10)->nullable();
            $t->string('error', 1000)->nullable();
            $t->dateTime('started_at', 6);
            $t->dateTime('finished_at', 6);
            $t->timestamps(6);
        });

        Schema::create('idempotency_keys', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('actor_id');
            $t->string('action', 60);
            $t->string('idempotency_key', 80)->collation('utf8mb4_bin');
            $t->char('request_hash', 64);
            $t->json('response')->nullable();
            $t->timestamps(6);
            $t->unique(['actor_id', 'action', 'idempotency_key'], 'uq_idempotency');
            $t->index('created_at');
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
            $t->dateTime('created_at', 6);
            $t->index(['action', 'created_at']);
            $t->index(['subject_type', 'subject_id']);
        });

        Schema::create('heartbeats', function (Blueprint $t) {
            $t->string('name', 40)->primary();
            $t->dateTime('last_run_at', 6);
        });
    }

    public function down(): void
    {
        foreach (['heartbeats', 'audit_logs', 'idempotency_keys', 'mail_attempts', 'outbox', 'notifications', 'message_attachments', 'attachments', 'internal_notes', 'ticket_messages', 'messages', 'mailboxes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
