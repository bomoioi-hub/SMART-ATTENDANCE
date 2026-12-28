<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use Auditable, HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    protected $attributes = ['is_active' => true, 'must_change_password' => false];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_enabled_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super-admin');
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_enabled_at !== null;
    }

    /** Peran administratif wajib 2FA bila kebijakan keamanan mengaktifkannya. */
    public function requiresTwoFactor(): bool
    {
        return setting('security.require_2fa_admin') && $this->can('security.privileged');
    }

    public function hasConsent(string $purpose): bool
    {
        return PrivacyConsent::where('user_id', $this->id)->where('purpose', $purpose)
            ->where('policy_version', config('attendance.privacy_policy_version'))->whereNull('withdrawn_at')->exists();
    }

    public function roleLabel(): string
    {
        return $this->roles->map(fn ($r) => $r->label ?: $r->name)->implode(', ') ?: 'Tanpa peran';
    }
}
