<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasActors;
use App\Services\Employee\HierarchyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use Auditable, HasActors, HasFactory, SoftDeletes;

    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    protected $attributes = ['is_active' => true, 'face_status' => 'none'];

    protected $hidden = ['nik'];

    protected function casts(): array
    {
        return [
            'nik' => 'encrypted',
            'is_active' => 'boolean',
            'joined_at' => 'date',
            'deactivated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function profile(): HasOne
    {
        return $this->hasOne(EmployeeProfile::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(EmployeeType::class, 'employee_type_id')->withTrashed();
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(EmployeePosition::class, 'position_id')->withTrashed();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'unit_id')->withTrashed();
    }

    public function subunit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'subunit_id')->withTrashed();
    }

    public function workLocation(): BelongsTo
    {
        return $this->belongsTo(WorkLocation::class)->withTrashed();
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'supervisor_id');
    }

    public function secondSupervisor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'second_supervisor_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'approver_id');
    }

    public function subordinates(): HasMany
    {
        return $this->hasMany(Employee::class, 'supervisor_id');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class, 'work_schedule_id');
    }

    public function supervisorHistory(): HasMany
    {
        return $this->hasMany(EmployeeSupervisor::class)->latest('valid_from')->latest('id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(EmployeeHistory::class)->latest('id');
    }

    public function devices(): HasMany
    {
        return $this->hasMany(RegisteredDevice::class);
    }

    public function faceTemplates(): HasMany
    {
        return $this->hasMany(FaceTemplate::class);
    }

    public function activeTemplate(): HasOne
    {
        return $this->hasOne(FaceTemplate::class)->where('is_active', true)->latestOfMany();
    }

    public function locationAccess(): HasMany
    {
        return $this->hasMany(EmployeeLocationAccess::class);
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function fullName(): string
    {
        return trim(($this->front_title ? $this->front_title.' ' : '').$this->name.($this->back_title ? ', '.$this->back_title : ''));
    }

    /** Pangkat yang boleh absen di beberapa tempat (bawaan: SVP), sebatas area yang didaftarkan Super Admin. */
    public function isMultiSite(): bool
    {
        $key = fn (?string $s) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $s)); // "S.V.P." sama dengan "SVP"
        $rank = $key($this->rank);

        return $rank !== '' && in_array($rank, array_map($key, explode(',', (string) setting('attendance.multi_site_ranks'))), true);
    }

    public function initials(): string
    {
        return collect(explode(' ', $this->name))->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode('');
    }

    public function scopeActive(Builder $q): void
    {
        $q->where($this->qualifyColumn('is_active'), true);
    }

    /** Batasi ke pegawai yang boleh dilihat pengguna: semua, bawahan (rekursif), atau diri sendiri. */
    public function scopeVisibleTo(Builder $q, User $user): void
    {
        if ($user->can('employees.view_all')) {
            return;
        }
        $own = $user->employee;
        if (! $own) {
            $q->whereRaw('1 = 0');

            return;
        }
        $ids = [$own->id];
        if ($user->can('team.view')) {
            $ids = array_merge($ids, app(HierarchyService::class)->descendantIds($own->id));
        }
        $q->whereIn($this->qualifyColumn('id'), $ids);
    }

    public function scopeSearch(Builder $q, ?string $term): void
    {
        if ($term = trim((string) $term)) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $q->where(fn ($w) => $w->where('employees.name', 'like', $like)->orWhere('nip', 'like', $like)->orWhere('employee_number', 'like', $like)->orWhere('employees.email', 'like', $like));
        }
    }
}
