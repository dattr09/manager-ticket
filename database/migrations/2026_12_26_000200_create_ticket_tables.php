<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Ticket, vòng xử lý, phân công, hạng mục, kiểm thử, giờ công, SLA. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_sequences', function (Blueprint $t) {
            $t->char('period', 6)->primary();
            $t->unsignedInteger('last_no')->default(0);
        });

        Schema::create('tickets', function (Blueprint $t) {
            $t->id();
            $t->string('code', 24)->unique();
            $t->unsignedInteger('version')->default(1);
            $t->unsignedInteger('cycle_no')->default(1);

            $t->foreignId('customer_id')->constrained();
            $t->unsignedBigInteger('website_id');
            $t->unsignedBigInteger('contact_id')->nullable();
            $t->string('environment', 20)->default('production');
            $t->string('source', 20)->default('email');
            $t->string('legacy_ref', 191)->nullable()->unique()->comment('Mã cũ khi nhập việc tồn');

            $t->string('sender_name')->nullable();
            $t->string('sender_email')->nullable();
            $t->string('subject');
            $t->mediumText('description');
            $t->json('details')->nullable()->comment('Trường bổ sung theo loại yêu cầu');
            $t->dateTime('received_at', 6);
            $t->foreignId('created_by')->constrained('users');

            $t->foreignId('category_id')->constrained();
            $t->char('priority', 2);
            $t->string('impact', 20);
            $t->string('urgency', 20);
            $t->string('priority_reason', 500)->nullable();
            $t->boolean('is_urgent')->default(false);
            $t->string('urgent_reason', 500)->nullable();
            $t->foreignId('urgent_by')->nullable()->constrained('users');
            $t->dateTime('urgent_at', 6)->nullable();
            $t->string('scope_status', 20)->default('unknown');

            $t->foreignId('support_owner_id')->constrained('users');
            $t->foreignId('team_id')->nullable()->constrained();
            $t->foreignId('assignee_id')->nullable()->constrained('users');
            $t->foreignId('reviewer_id')->nullable()->constrained('users');

            $t->string('status', 20)->default('NEW');
            $t->string('next_action', 500)->nullable();
            $t->dateTime('next_action_at', 6)->nullable();
            $t->foreignId('service_id')->nullable()->constrained();
            $t->dateTime('first_response_at', 6)->nullable();
            $t->boolean('delivery_failed')->default(false);

            $t->dateTime('requested_due_at', 6)->nullable();
            $t->dateTime('committed_due_at', 6)->nullable();
            $t->dateTime('first_response_due_at', 6)->nullable();
            $t->dateTime('resolution_due_at', 6)->nullable();
            $t->dateTime('eta_due_at', 6)->nullable();

            $t->text('resolution_summary')->nullable();
            $t->text('root_cause')->nullable();
            $t->dateTime('resolved_at', 6)->nullable();
            $t->dateTime('closed_at', 6)->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users');
            $t->string('close_reason', 30)->nullable();
            $t->timestamps(6);

            $t->foreign(['website_id', 'customer_id'])->references(['id', 'customer_id'])->on('websites');
            $t->foreign(['contact_id', 'customer_id'])->references(['id', 'customer_id'])->on('contacts');
            $t->index(['team_id', 'status', 'next_action_at']);
            $t->index(['assignee_id', 'status', 'next_action_at']);
            $t->index(['support_owner_id', 'status', 'next_action_at']);
            $t->index(['reviewer_id', 'status']);
            $t->index(['website_id', 'received_at']);
            $t->index(['status', 'next_action_at']);
            $t->index('created_at');
        });

        Schema::create('ticket_cycles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->unsignedInteger('cycle_no');
            $t->string('open_reason', 1000)->nullable();
            $t->dateTime('opened_at', 6);
            $t->foreignId('opened_by')->constrained('users');
            $t->dateTime('resolved_at', 6)->nullable();
            $t->dateTime('closed_at', 6)->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users');
            $t->string('close_reason', 30)->nullable();
            $t->text('close_evidence')->nullable();
            $t->text('summary')->nullable();
            $t->timestamps(6);
            $t->unique(['ticket_id', 'cycle_no']);
        });

        Schema::create('assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->unsignedInteger('cycle_no');
            $t->foreignId('team_id')->constrained();
            $t->foreignId('assignee_id')->constrained('users');
            $t->foreignId('assigned_by')->constrained('users');
            $t->text('handover')->nullable();
            $t->dateTime('assigned_at', 6);
            $t->dateTime('accept_due_at', 6)->nullable();
            $t->dateTime('accepted_at', 6)->nullable();
            $t->dateTime('started_at', 6)->nullable();
            $t->dateTime('ended_at', 6)->nullable();
            $t->string('end_reason', 1000)->nullable();
            $t->unsignedBigInteger('current_ticket_id')->nullable()->storedAs('CASE WHEN ended_at IS NULL THEN ticket_id ELSE NULL END');
            $t->timestamps(6);
            $t->unique('current_ticket_id', 'uq_one_current_assignment');
            $t->index(['assignee_id', 'ended_at']);
        });

        Schema::create('waiting_periods', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->unsignedInteger('cycle_no');
            $t->string('previous_status', 20);
            $t->string('reason', 20);
            $t->string('waiting_for');
            $t->text('request');
            $t->string('external_ref')->nullable();
            $t->dateTime('started_at', 6);
            $t->dateTime('remind_at', 6);
            $t->foreignId('created_by')->constrained('users');
            $t->dateTime('ended_at', 6)->nullable();
            $t->foreignId('ended_by')->nullable()->constrained('users');
            $t->text('evidence')->nullable();
            $t->unsignedBigInteger('open_ticket_id')->nullable()->storedAs('CASE WHEN ended_at IS NULL THEN ticket_id ELSE NULL END');
            $t->timestamps(6);
            $t->unique('open_ticket_id', 'uq_one_open_waiting');
        });

        Schema::create('ticket_participants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->boolean('can_work')->default(false)->comment('Được ghi chú và ghi giờ, khác với chỉ theo dõi');
            $t->dateTime('expires_at', 6)->nullable();
            $t->foreignId('granted_by')->constrained('users');
            $t->timestamps(6);
            $t->unique(['ticket_id', 'user_id']);
        });

        Schema::create('ticket_tags', function (Blueprint $t) {
            $t->foreignId('ticket_id')->constrained();
            $t->foreignId('tag_id')->constrained();
            $t->primary(['ticket_id', 'tag_id']);
        });

        Schema::create('ticket_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->string('label', 120);
            $t->string('url', 1000);
            $t->string('scope', 20)->default('internal');
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps(6);
        });

        Schema::create('ticket_relations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('source_ticket_id')->constrained('tickets');
            $t->foreignId('target_ticket_id')->constrained('tickets');
            $t->string('type', 20)->comment('related, blocks, duplicate_of');
            $t->string('waived_reason', 1000)->nullable();
            $t->foreignId('waived_by')->nullable()->constrained('users');
            $t->foreignId('created_by')->constrained('users');
            $t->timestamps(6);
            $t->unique(['source_ticket_id', 'target_ticket_id', 'type'], 'uq_ticket_relation');
        });

        Schema::create('ticket_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->unsignedInteger('position');
            $t->string('source_no', 30)->nullable()->comment('Số dòng trong email hoặc file audit của khách');
            $t->string('title', 500);
            $t->text('acceptance_criteria')->nullable();
            $t->boolean('is_required')->default(true);
            $t->string('status', 20)->default('todo')->comment('todo, doing, waiting, testing, passed, failed, withdrawn');
            $t->unsignedInteger('revision')->default(1)->comment('Tăng khi có bản sửa mới, kết quả test cũ hết hiệu lực');
            $t->boolean('requires_approval')->default(false);
            $t->foreignId('assignee_id')->nullable()->constrained('users');
            $t->unsignedInteger('estimate_seconds')->nullable();
            $t->text('client_result')->nullable()->comment('Kết quả đã duyệt để gửi khách');
            $t->string('client_url', 1000)->nullable();
            $t->text('note')->nullable();
            $t->timestamps(6);
            $t->unique(['ticket_id', 'position']);
            $t->unique(['id', 'ticket_id']);
        });

        Schema::create('checklist_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->foreignId('ticket_item_id')->constrained();
            $t->string('label', 1000);
            $t->boolean('is_required')->default(true);
            $t->dateTime('done_at', 6)->nullable();
            $t->foreignId('done_by')->nullable()->constrained('users');
            $t->text('result')->nullable();
            $t->string('na_reason', 1000)->nullable();
            $t->foreignId('na_approved_by')->nullable()->constrained('users');
            $t->timestamps(6);
        });

        Schema::create('test_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->foreignId('ticket_item_id')->constrained();
            $t->unsignedInteger('cycle_no');
            $t->unsignedInteger('item_revision');
            $t->string('build_ref')->nullable();
            $t->string('environment', 20);
            $t->string('device')->nullable();
            $t->text('steps')->nullable();
            $t->text('expected')->nullable();
            $t->text('actual')->nullable();
            $t->string('result', 10)->comment('pass, fail, blocked');
            $t->text('evidence');
            $t->foreignId('tested_by')->constrained('users');
            $t->dateTime('tested_at', 6);
            $t->timestamps(6);
            $t->index(['ticket_item_id', 'id']);
        });

        Schema::create('test_handoffs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->unsignedInteger('cycle_no');
            $t->text('changes');
            $t->string('build_ref')->nullable();
            $t->string('environment', 20);
            $t->text('how_to_test');
            $t->foreignId('reviewer_id')->constrained('users');
            $t->foreignId('submitted_by')->constrained('users');
            $t->timestamps(6);
        });

        Schema::create('approvals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->foreignId('ticket_item_id')->nullable()->constrained();
            $t->string('kind', 20)->comment('cost, scope, production, exception, closing');
            $t->foreignId('root_id')->nullable()->constrained('approvals')->comment('Bản đầu tiên của cùng phiếu');
            $t->unsignedInteger('version')->default(1);
            $t->string('title', 500);
            $t->text('scope');
            $t->string('estimate')->nullable();
            $t->decimal('amount', 15, 2)->nullable();
            $t->char('currency', 3)->nullable();
            $t->text('conditions')->nullable();
            $t->string('decision', 20)->default('pending')->comment('pending, approved, rejected, superseded');
            $t->string('decided_by_party', 20)->nullable()->comment('customer hoặc internal');
            $t->string('approver_name')->nullable();
            $t->dateTime('decided_at', 6)->nullable();
            $t->text('evidence')->nullable();
            $t->foreignId('created_by')->constrained('users');
            $t->foreignId('recorded_by')->nullable()->constrained('users');
            $t->timestamps(6);
            $t->unique(['root_id', 'version']);
        });

        Schema::create('change_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->unsignedInteger('cycle_no');
            $t->string('environment', 20);
            $t->string('risk', 10)->default('normal');
            $t->text('summary');
            $t->string('build_ref')->nullable();
            $t->string('approver')->nullable();
            $t->string('backup_ref', 500)->nullable();
            $t->text('rollback_plan')->nullable();
            $t->text('stop_criteria')->nullable();
            $t->foreignId('performed_by')->constrained('users');
            $t->dateTime('deployed_at', 6);
            $t->dateTime('rolled_back_at', 6)->nullable();
            $t->text('rollback_result')->nullable();
            $t->json('item_ids');
            $t->timestamps(6);
        });

        Schema::create('work_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->foreignId('ticket_item_id')->nullable()->constrained();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('team_id')->nullable()->constrained()->comment('Nhóm tại thời điểm làm');
            $t->string('kind', 20)->comment('analysis, fix, test, deploy, communication');
            $t->dateTime('started_at', 6);
            $t->dateTime('ended_at', 6)->nullable();
            $t->unsignedInteger('seconds')->nullable();
            $t->string('description', 1000)->nullable();
            $t->string('manual_reason', 500)->nullable();
            $t->dateTime('voided_at', 6)->nullable();
            $t->foreignId('replaced_by_id')->nullable()->constrained('work_logs');
            $t->unsignedInteger('billable_seconds')->nullable();
            $t->foreignId('billable_approved_by')->nullable()->constrained('users');
            $t->unsignedBigInteger('running_user_id')->nullable()->storedAs('CASE WHEN ended_at IS NULL AND voided_at IS NULL THEN user_id ELSE NULL END');
            $t->timestamps(6);
            $t->unique('running_user_id', 'uq_one_running_timer');
            $t->index(['user_id', 'started_at']);
        });
        DB::statement('ALTER TABLE work_logs ADD CONSTRAINT chk_log_interval CHECK (ended_at IS NULL OR ended_at > started_at)');
        DB::statement('ALTER TABLE ticket_relations ADD CONSTRAINT chk_relation_not_self CHECK (source_ticket_id <> target_ticket_id)');

        Schema::create('sla_targets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->unsignedInteger('cycle_no');
            $t->string('type', 20)->comment('first_response, resolution, eta');
            $t->foreignId('policy_id')->constrained('sla_policies');
            $t->json('snapshot')->comment('Bản chụp chính sách, lịch, ngày nghỉ khi áp dụng');
            $t->char('priority', 2);
            $t->dateTime('started_at', 6);
            $t->unsignedInteger('duration_seconds');
            $t->dateTime('due_at', 6);
            $t->dateTime('met_at', 6)->nullable();
            $t->dateTime('breached_at', 6)->nullable();
            $t->string('state', 12)->default('running')->comment('running, paused, met, cancelled');
            $t->timestamps(6);
            $t->unique(['ticket_id', 'cycle_no', 'type']);
            $t->index(['state', 'due_at']);
        });

        Schema::create('ticket_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->unsignedInteger('cycle_no');
            $t->foreignId('actor_id')->nullable()->constrained('users');
            $t->string('type', 40);
            $t->string('from_status', 20)->nullable();
            $t->string('to_status', 20)->nullable();
            $t->string('summary', 1000);
            $t->json('data')->nullable();
            $t->dateTime('created_at', 6);
            $t->index(['ticket_id', 'id']);
            $t->index(['type', 'created_at']);
        });

        Schema::create('saved_filters', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('name', 80);
            $t->json('filters');
            $t->timestamps(6);
            $t->unique(['user_id', 'name']);
        });
    }

    public function down(): void
    {
        foreach (['saved_filters', 'ticket_events', 'sla_targets', 'work_logs', 'change_records', 'approvals', 'test_handoffs', 'test_runs', 'checklist_items', 'ticket_items', 'ticket_relations', 'ticket_links', 'ticket_tags', 'ticket_participants', 'waiting_periods', 'assignments', 'ticket_cycles', 'tickets', 'ticket_sequences'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
