<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $t) {
            $t->string('label')->nullable()->after('name');
            $t->string('description')->nullable()->after('label');
            $t->boolean('is_system')->default(false)->after('description');
        });
        Schema::table('permissions', function (Blueprint $t) {
            $t->string('label')->nullable()->after('name');
            $t->string('group')->nullable()->after('label');
        });

        Schema::create('institutions', function (Blueprint $t) {
            $t->id();
            $t->string('app_name', 100)->default('SMART ATTENDANCE AI');
            $t->string('name');
            $t->text('address')->nullable();
            $t->string('city', 100)->nullable();
            $t->string('phone', 50)->nullable();
            $t->string('email')->nullable();
            $t->string('website')->nullable();
            $t->string('app_logo_path')->nullable();
            $t->string('logo_path')->nullable();
            $t->string('favicon_path')->nullable();
            $t->string('primary_color', 9)->default('#0b6e4f');
            $t->string('footer_text')->nullable();
            $t->string('login_headline')->nullable();
            $t->text('login_subtext')->nullable();
            $t->string('report_header')->nullable();
            $t->string('report_signatory_name')->nullable();
            $t->string('report_signatory_title')->nullable();
            $t->string('report_signatory_nip', 50)->nullable();
            $this->actors($t);
            $t->timestamps();
        });

        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $this->actors($t);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('organizational_units', function (Blueprint $t) {
            $t->id();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('organizational_units')->nullOnDelete();
            $t->string('code', 30)->unique();
            $t->string('name');
            $t->string('type', 50)->nullable();
            $t->boolean('is_active')->default(true);
            $this->actors($t);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('employee_types', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $this->actors($t);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('employee_positions', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name');
            $t->unsignedSmallInteger('level')->default(9)->comment('1 = tertinggi');
            $t->boolean('is_active')->default(true);
            $this->actors($t);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('work_locations', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name');
            $t->string('category', 50)->nullable();
            $t->text('address')->nullable();
            $t->boolean('is_active')->default(true);
            $this->actors($t);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('work_schedules', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name');
            $t->string('type', 20)->default('regular')->comment('regular|flexible|ramadan|special');
            $t->json('work_days')->comment('ISO weekday 1-7');
            $t->json('day_overrides')->nullable()->comment('{"5":{"start_time":"07:30","end_time":"16:30"}}');
            $this->timing($t);
            $t->foreignId('unit_id')->nullable()->constrained('organizational_units')->nullOnDelete();
            $t->date('valid_from')->nullable();
            $t->date('valid_until')->nullable();
            $t->integer('priority')->default(0);
            $t->boolean('is_default')->default(false);
            $t->boolean('is_active')->default(true);
            $this->actors($t);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('shift_templates', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name');
            $t->string('color', 9)->default('#0b6e4f');
            $this->timing($t);
            $t->boolean('is_active')->default(true);
            $this->actors($t);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('holiday_calendars', function (Blueprint $t) {
            $t->id();
            $t->date('date');
            $t->string('name');
            $t->string('type', 20)->default('nasional')->comment('nasional|cuti_bersama|institusi');
            $t->foreignId('unit_id')->nullable()->constrained('organizational_units')->nullOnDelete();
            $this->actors($t);
            $t->timestamps();
            $t->index('date');
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $t->string('employee_number', 40)->unique();
            $t->string('nip', 40)->nullable()->unique();
            $t->text('nik')->nullable()->comment('terenkripsi');
            $t->string('name');
            $t->string('front_title', 50)->nullable();
            $t->string('back_title', 80)->nullable();
            $t->string('email')->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('employment_status', 50)->nullable();
            $t->foreignId('employee_type_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('position_id')->nullable()->constrained('employee_positions')->nullOnDelete();
            $t->string('rank', 60)->nullable();
            $t->string('grade', 20)->nullable();
            $t->foreignId('unit_id')->nullable()->constrained('organizational_units')->nullOnDelete();
            $t->foreignId('subunit_id')->nullable()->constrained('organizational_units')->nullOnDelete();
            $t->foreignId('work_location_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('supervisor_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->foreignId('second_supervisor_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->foreignId('approver_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->foreignId('work_schedule_id')->nullable()->constrained()->nullOnDelete();
            $t->date('joined_at')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamp('deactivated_at')->nullable();
            $t->string('face_status', 20)->default('none')->comment('none|enrolled|reset_authorized');
            $this->actors($t);
            $t->timestamps();
            $t->softDeletes();
            $t->index(['unit_id', 'is_active']);
            $t->index('name');
        });

        Schema::create('employee_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('photo_path')->nullable();
            $t->string('gender', 10)->nullable();
            $t->date('birth_date')->nullable();
            $t->text('address')->nullable();
            $t->string('emergency_contact')->nullable();
            $t->timestamps();
        });

        Schema::create('employee_supervisors', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->foreignId('supervisor_id')->constrained('employees')->cascadeOnDelete();
            $t->string('type', 20)->comment('direct|indirect|acting|approver');
            $t->date('valid_from');
            $t->date('valid_until')->nullable();
            $t->string('notes')->nullable();
            $this->actors($t);
            $t->timestamps();
            $t->index(['employee_id', 'type', 'valid_until']);
        });

        Schema::create('employee_histories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->string('event', 40);
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->date('effective_date');
            $t->string('reason')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('approval_delegations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('delegator_id')->constrained('employees')->cascadeOnDelete();
            $t->foreignId('delegate_id')->constrained('employees')->cascadeOnDelete();
            $t->date('valid_from');
            $t->date('valid_until');
            $t->string('reason')->nullable();
            $t->boolean('is_active')->default(true);
            $this->actors($t);
            $t->timestamps();
            $t->index(['delegator_id', 'valid_from', 'valid_until']);
        });

        Schema::create('employee_shifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->foreignId('shift_template_id')->nullable()->comment('null = libur')->constrained()->nullOnDelete();
            $t->boolean('is_off')->default(false);
            $this->actors($t);
            $t->timestamps();
            $t->unique(['employee_id', 'date']);
        });
    }

    private function actors(Blueprint $t): void
    {
        $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
    }

    private function timing(Blueprint $t): void
    {
        $t->time('start_time');
        $t->time('end_time');
        $t->boolean('crosses_midnight')->default(false);
        $t->unsignedSmallInteger('checkin_open_minutes')->default(120)->comment('menit sebelum jam masuk');
        $t->unsignedSmallInteger('checkin_close_minutes')->default(240)->comment('menit setelah jam masuk');
        $t->unsignedSmallInteger('checkout_close_minutes')->default(360)->comment('menit setelah jam pulang');
        $t->unsignedSmallInteger('late_tolerance_minutes')->default(0);
        $t->unsignedSmallInteger('early_leave_tolerance_minutes')->default(0);
        $t->time('break_start')->nullable();
        $t->unsignedSmallInteger('break_minutes')->default(60);
        $t->unsignedSmallInteger('effective_minutes')->default(480);
        $t->unsignedSmallInteger('overtime_after_minutes')->default(30);
        $t->unsignedSmallInteger('flex_minutes')->default(0)->comment('jadwal fleksibel: rentang geser jam masuk');
    }

    public function down(): void
    {
        foreach (['employee_shifts', 'approval_delegations', 'employee_histories', 'employee_supervisors', 'employee_profiles', 'employees', 'holiday_calendars', 'shift_templates', 'work_schedules', 'work_locations', 'employee_positions', 'employee_types', 'organizational_units', 'departments', 'institutions'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
