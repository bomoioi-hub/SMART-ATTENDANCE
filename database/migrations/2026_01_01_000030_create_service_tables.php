<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_types', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name');
            $t->string('attendance_status', 20)->default('cuti')->comment('cuti|sakit');
            $t->unsignedSmallInteger('annual_quota')->nullable()->comment('null = tanpa kuota');
            $t->unsignedSmallInteger('max_days')->nullable();
            $t->boolean('requires_document')->default(false);
            $t->boolean('is_active')->default(true);
            $this->actors($t);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('leave_balances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->foreignId('leave_type_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('year');
            $t->unsignedSmallInteger('quota');
            $t->unsignedSmallInteger('used')->default(0);
            $t->timestamps();
            $t->unique(['employee_id', 'leave_type_id', 'year']);
        });

        Schema::create('leave_requests', function (Blueprint $t) {
            $this->request($t);
            $t->foreignId('leave_type_id')->constrained();
            $t->unsignedSmallInteger('working_days')->default(0);
        });
        Schema::create('permission_requests', function (Blueprint $t) {
            $this->request($t);
            $t->string('kind', 20)->comment('pribadi|terlambat|pulang_awal|tidak_masuk|wfh|wfa');
        });
        Schema::create('official_travel_requests', function (Blueprint $t) {
            $this->request($t);
            $t->string('kind', 20)->default('dinas_luar')->comment('dinas_luar|perjalanan_dinas');
            $t->string('destination');
            $t->foreignId('geofence_polygon_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::create('overtime_requests', function (Blueprint $t) {
            $this->request($t);
            $t->time('start_time');
            $t->time('end_time');
            $t->unsignedInteger('approved_minutes')->default(0);
        });
        Schema::create('attendance_corrections', function (Blueprint $t) {
            $this->request($t);
            $t->foreignId('attendance_record_id')->nullable()->constrained()->nullOnDelete();
            $t->dateTime('requested_in')->nullable();
            $t->dateTime('requested_out')->nullable();
            $t->json('before')->nullable();
        });

        Schema::create('approval_workflows', function (Blueprint $t) {
            $t->id();
            $t->string('request_type', 30)->unique();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $this->actors($t);
            $t->timestamps();
        });
        Schema::create('approval_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('approval_workflow_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('sequence');
            $t->string('approver_type', 30)->comment('direct_supervisor|second_supervisor|approving_official|role|employee');
            $t->string('role_name')->nullable();
            $t->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['approval_workflow_id', 'sequence']);
        });
        Schema::create('approval_tasks', function (Blueprint $t) {
            $t->id();
            $t->morphs('requestable');
            $t->unsignedSmallInteger('sequence');
            $t->string('approver_type', 30);
            $t->foreignId('approver_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->string('role_name')->nullable();
            $t->string('status', 20)->default('waiting')->comment('waiting|pending|approved|rejected|skipped');
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('decided_at')->nullable();
            $t->string('notes', 1000)->nullable();
            $t->timestamps();
            $t->index(['status', 'approver_employee_id']);
        });
        Schema::create('approval_histories', function (Blueprint $t) {
            $t->id();
            $t->morphs('requestable');
            $t->unsignedSmallInteger('sequence')->nullable();
            $t->string('action', 20)->comment('submitted|approved|rejected|cancelled|skipped');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('on_behalf_of')->nullable()->constrained('employees')->nullOnDelete();
            $t->string('notes', 1000)->nullable();
            $t->timestamps();
        });

        Schema::create('ai_models', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('purpose', 40)->comment('late_prediction|anomaly|clustering');
            $t->string('algorithm', 80);
            $t->string('version', 60)->unique();
            $t->unsignedInteger('samples')->default(0);
            $t->json('metrics')->nullable();
            $t->json('baseline_metrics')->nullable();
            $t->json('feature_importance')->nullable();
            $t->boolean('beats_baseline')->default(false);
            $t->boolean('is_active')->default(false);
            $t->dateTime('trained_at');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('ai_predictions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ai_model_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('target_date');
            $t->decimal('probability', 6, 4);
            $t->decimal('confidence', 6, 4);
            $t->json('explanation')->nullable();
            $t->boolean('actual')->nullable()->comment('diisi setelah hari berlalu untuk pemantauan model');
            $t->timestamps();
            $t->unique(['ai_model_id', 'employee_id', 'target_date'], 'ai_pred_unique');
        });
        Schema::create('anomaly_detections', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->dateTime('occurred_at');
            $t->string('type', 40);
            $t->string('source', 10)->default('rule')->comment('rule|ml');
            $t->string('risk_level', 10)->comment('low|medium|high');
            $t->text('explanation');
            $t->json('evidence')->nullable();
            $t->string('status', 20)->default('open')->comment('open|under_review|verified|false_positive');
            $t->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('reviewer_notes')->nullable();
            $t->string('decision')->nullable();
            $t->dateTime('reviewed_at')->nullable();
            $t->timestamps();
            $t->index(['employee_id', 'type', 'occurred_at']);
            $t->index(['status', 'risk_level']);
        });

        Schema::create('scoring_policies', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name');
            $t->text('formula');
            $t->json('weights')->nullable();
            $t->boolean('is_active')->default(false);
            $this->actors($t);
            $t->timestamps();
        });
        Schema::create('remuneration_rules', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name');
            $t->string('type', 15)->comment('allowance|deduction');
            $t->text('formula');
            $t->json('parameters')->nullable();
            $t->foreignId('employee_type_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedSmallInteger('sequence')->default(1);
            $t->boolean('is_active')->default(true);
            $this->actors($t);
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('remuneration_periods', function (Blueprint $t) {
            $t->id();
            $t->char('period', 7)->unique();
            $t->string('status', 15)->default('simulated')->comment('simulated|submitted|approved');
            $t->json('rules_snapshot')->nullable();
            $t->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('approved_at')->nullable();
            $t->string('notes', 1000)->nullable();
            $this->actors($t);
            $t->timestamps();
        });
        Schema::create('remuneration_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('remuneration_period_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->json('metrics');
            $t->json('items');
            $t->decimal('total_allowance', 15, 2)->default(0);
            $t->decimal('total_deduction', 15, 2)->default(0);
            $t->decimal('net', 15, 2)->default(0);
            $t->timestamps();
            $t->unique(['remuneration_period_id', 'employee_id'], 'rem_result_unique');
        });

        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->char('endpoint_hash', 64)->unique();
            $t->text('endpoint');
            $t->string('public_key');
            $t->string('auth_token');
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('user_name')->nullable();
            $t->string('event', 60);
            $t->nullableMorphs('auditable');
            $t->string('description')->nullable();
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->string('reason')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->string('user_agent', 500)->nullable();
            $t->dateTime('created_at');
            $t->index(['event', 'created_at']);
        });
        Schema::create('licenses', function (Blueprint $t) {
            $t->id();
            $t->string('mode', 10)->comment('trial|full');
            $t->string('method', 20)->nullable()->comment('key|signed_token|online');
            $t->string('key_fingerprint', 32)->nullable();
            $t->dateTime('installed_at');
            $t->dateTime('trial_ends_at');
            $t->dateTime('activated_at')->nullable();
            $t->dateTime('last_seen_at')->nullable();
            $t->string('signature', 64);
            $t->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('installation_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('system_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('backup_histories', function (Blueprint $t) {
            $t->id();
            $t->string('filename');
            $t->string('type', 15)->comment('manual|scheduled|pre_restore|restore');
            $t->unsignedBigInteger('size')->default(0);
            $t->char('checksum', 64)->nullable();
            $t->string('status', 15);
            $t->string('message', 1000)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('privacy_consents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('purpose', 30)->comment('biometric|location');
            $t->string('policy_version', 20);
            $t->dateTime('granted_at');
            $t->dateTime('withdrawn_at')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->timestamps();
        });
        Schema::create('privacy_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('type', 20)->comment('objection|erasure|access|rectification');
            $t->text('message');
            $t->string('status', 20)->default('open')->comment('open|resolved|declined');
            $t->text('response')->nullable();
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('handled_at')->nullable();
            $t->timestamps();
        });
    }

    private function request(Blueprint $t): void
    {
        $t->id();
        $t->string('request_no', 40)->unique();
        $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
        $t->date('start_date');
        $t->date('end_date');
        $t->text('reason');
        $t->string('document_path')->nullable();
        $t->string('document_name')->nullable();
        $t->string('status', 20)->default('draft')->comment('draft|submitted|pending|approved|rejected|cancelled');
        $t->dateTime('submitted_at')->nullable();
        $t->dateTime('decided_at')->nullable();
        $this->actors($t);
        $t->timestamps();
        $t->softDeletes();
        $t->index(['employee_id', 'status', 'start_date']);
    }

    private function actors(Blueprint $t): void
    {
        $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
    }

    public function down(): void
    {
        foreach (['privacy_requests', 'privacy_consents', 'backup_histories', 'system_settings', 'installation_settings', 'licenses', 'audit_logs', 'push_subscriptions', 'notifications', 'remuneration_results', 'remuneration_periods', 'remuneration_rules', 'scoring_policies', 'anomaly_detections', 'ai_predictions', 'ai_models', 'approval_histories', 'approval_tasks', 'approval_steps', 'approval_workflows', 'attendance_corrections', 'overtime_requests', 'official_travel_requests', 'permission_requests', 'leave_requests', 'leave_balances', 'leave_types'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
