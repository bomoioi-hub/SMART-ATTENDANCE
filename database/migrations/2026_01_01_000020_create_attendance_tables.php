<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('geofence_polygons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('work_location_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->longText('geojson')->comment('Geometry GeoJSON Polygon/MultiPolygon, urutan [longitude, latitude]');
            $t->double('area_m2')->default(0);
            $t->double('min_lat');
            $t->double('min_lng');
            $t->double('max_lat');
            $t->double('max_lng');
            $t->string('color', 9)->default('#0b6e4f');
            $t->string('access_mode', 20)->default('all')->comment('all|restricted');
            $t->boolean('is_travel_area')->default(false);
            $t->json('active_days')->nullable();
            $t->time('time_start')->nullable();
            $t->time('time_end')->nullable();
            $t->date('valid_from')->nullable();
            $t->date('valid_until')->nullable();
            $t->boolean('is_active')->default(true);
            $this->actors($t);
            $t->timestamps();
            $t->softDeletes();
            $t->index(['is_active', 'access_mode']);
        });

        Schema::create('employee_location_access', function (Blueprint $t) {
            $t->id();
            $t->foreignId('geofence_polygon_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('unit_id')->nullable()->constrained('organizational_units')->cascadeOnDelete();
            $t->date('valid_from')->nullable();
            $t->date('valid_until')->nullable();
            $this->actors($t);
            $t->timestamps();
            $t->unique(['geofence_polygon_id', 'employee_id'], 'ela_polygon_employee_unique');
            $t->unique(['geofence_polygon_id', 'unit_id'], 'ela_polygon_unit_unique');
        });

        Schema::create('registered_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->char('device_hash', 64);
            $t->string('label')->nullable();
            $t->string('user_agent', 500)->nullable();
            $t->string('status', 20)->default('active')->comment('active|pending|blocked');
            $t->timestamp('first_seen_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['employee_id', 'device_hash']);
            $t->index('device_hash');
        });

        Schema::create('liveness_challenges', function (Blueprint $t) {
            $t->id();
            $t->uuid()->unique();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->string('purpose', 30)->comment('enrollment|check_in|check_out|...');
            $t->char('nonce_hash', 64);
            $t->char('session_hash', 64);
            $t->json('sequence');
            $t->unsignedInteger('last_batch')->default(0);
            $t->unsignedSmallInteger('attempt')->default(1);
            $t->string('status', 20)->default('issued')->comment('issued|streaming|consumed|failed|expired');
            $t->foreignId('device_id')->nullable()->constrained('registered_devices')->nullOnDelete();
            $t->string('ip_address', 45)->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('consumed_at')->nullable();
            $t->timestamps();
            $t->index(['employee_id', 'purpose', 'created_at']);
        });

        Schema::create('liveness_results', function (Blueprint $t) {
            $t->id();
            $t->foreignId('liveness_challenge_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('result', 30);
            $t->decimal('passive_score', 6, 4)->nullable();
            $t->decimal('temporal_score', 6, 4)->nullable();
            $t->decimal('active_score', 6, 4)->nullable();
            $t->decimal('quality_score', 6, 4)->nullable();
            $t->unsignedSmallInteger('frames_analyzed')->default(0);
            $t->json('details')->nullable();
            $t->timestamps();
        });

        Schema::create('face_enrollments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->foreignId('liveness_challenge_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 20)->comment('completed|failed');
            $t->string('reason_code', 40)->nullable();
            $t->unsignedSmallInteger('frames_used')->default(0);
            $t->decimal('quality_score', 6, 4)->nullable();
            $t->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('face_templates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->foreignId('face_enrollment_id')->nullable()->constrained()->nullOnDelete();
            $t->longText('embedding')->comment('terenkripsi AES-256-GCM dengan BIOMETRIC_KEY');
            $t->string('model', 80);
            $t->unsignedSmallInteger('dimension');
            $t->decimal('quality_score', 6, 4)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamp('enrolled_at')->nullable();
            $t->timestamps();
            $t->index(['employee_id', 'is_active']);
        });

        Schema::create('attendance_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('work_date');
            $t->foreignId('work_schedule_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('shift_template_id')->nullable()->constrained()->nullOnDelete();
            $t->string('schedule_name')->nullable();
            $t->dateTime('scheduled_in')->nullable();
            $t->dateTime('scheduled_out')->nullable();
            $t->dateTime('check_in_at')->nullable();
            $t->dateTime('check_out_at')->nullable();
            $t->string('status', 30)->comment('lihat App\\Enums\\DayStatus');
            $t->string('in_status', 20)->nullable();
            $t->string('out_status', 20)->nullable();
            $t->unsignedInteger('late_minutes')->default(0);
            $t->unsignedInteger('early_minutes')->default(0);
            $t->unsignedInteger('break_minutes')->default(0);
            $t->unsignedInteger('work_minutes')->default(0);
            $t->unsignedInteger('overtime_minutes')->default(0);
            $t->boolean('is_corrected')->default(false);
            $t->boolean('needs_verification')->default(false);
            $t->boolean('is_closed')->default(false);
            $t->nullableMorphs('source');
            $t->string('notes')->nullable();
            $this->actors($t);
            $t->timestamps();
            $t->unique(['employee_id', 'work_date']);
            $t->index(['work_date', 'status']);
        });

        Schema::create('attendance_verifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->foreignId('liveness_challenge_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 20);
            $t->string('result', 20)->comment('accepted|rejected|pending');
            $t->string('reason_code', 40)->nullable();
            $t->decimal('face_similarity', 6, 4)->nullable();
            $t->decimal('face_threshold', 6, 4)->nullable();
            $t->decimal('liveness_score', 6, 4)->nullable();
            $t->decimal('liveness_threshold', 6, 4)->nullable();
            $t->string('geofence_result', 30)->nullable();
            $t->string('model_version', 120)->nullable();
            $t->unsignedInteger('latency_ms')->nullable();
            $t->timestamps();
            $t->index(['employee_id', 'result', 'created_at'], 'av_emp_result_idx');
        });

        Schema::create('attendance_events', function (Blueprint $t) {
            $t->id();
            $t->string('receipt_no', 40)->unique();
            $t->foreignId('attendance_record_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->string('type', 20)->comment('check_in|check_out|break_start|break_end|overtime_in|overtime_out|travel_in|travel_out');
            $t->dateTime('occurred_at')->comment('waktu server');
            $t->double('latitude')->nullable();
            $t->double('longitude')->nullable();
            $t->double('accuracy')->nullable();
            $t->dateTime('client_timestamp')->nullable();
            $t->foreignId('geofence_polygon_id')->nullable()->constrained()->nullOnDelete();
            $t->string('geofence_result', 30)->nullable();
            $t->double('distance_m')->nullable();
            $t->string('method', 20)->default('live_ai')->comment('live_ai|manual_request|admin|correction');
            $t->string('status', 20)->default('accepted')->comment('accepted|pending|rejected');
            $t->string('reason')->nullable();
            $t->foreignId('attendance_verification_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('device_id')->nullable()->constrained('registered_devices')->nullOnDelete();
            $t->string('ip_address', 45)->nullable();
            $t->string('user_agent', 500)->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('reviewed_at')->nullable();
            $t->string('review_notes')->nullable();
            $t->timestamps();
            $t->index(['employee_id', 'type', 'occurred_at']);
            $t->index(['status', 'occurred_at']);
        });
    }

    private function actors(Blueprint $t): void
    {
        $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
    }

    public function down(): void
    {
        foreach (['attendance_events', 'attendance_verifications', 'attendance_records', 'face_templates', 'face_enrollments', 'liveness_results', 'liveness_challenges', 'registered_devices', 'employee_location_access', 'geofence_polygons'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
