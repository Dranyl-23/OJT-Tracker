<?php

namespace App\Models;

use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use SensitiveParameter;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'avatar_path', 'google_id', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_STUDENT = 'student';

    public const ROLE_ADMIN = 'admin';

    /**
     * Match the database default so freshly created models expose the role
     * before a refresh (e.g. the registration response).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'student',
        'open_session_reminder_enabled' => true,
        'open_session_reminder_minutes' => 30,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'avatar_updated_at' => 'datetime',
            'password' => 'hashed',
            'role' => 'string',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'open_session_reminder_enabled' => 'boolean',
            'open_session_reminder_minutes' => 'integer',
            'onboarding_completed_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function isEnvAdmin(): bool
    {
        $allowlist = config('auth.admin_emails', []);
        if (! is_array($allowlist) || $allowlist === []) {
            return false;
        }

        $email = strtolower(trim((string) $this->email));

        return $email !== '' && in_array($email, $allowlist, true);
    }

    public function isAdmin(): bool
    {
        if ($this->role === self::ROLE_ADMIN) {
            return true;
        }

        if (! $this->isEnvAdmin()) {
            return false;
        }

        return ! config('auth.require_email_verification', false) || $this->hasVerifiedEmail();
    }

    public function hasCompletedOnboarding(): bool
    {
        return $this->onboarding_completed_at !== null;
    }

    public function hasPassword(): bool
    {
        return filled($this->password);
    }

    public function hasGoogleLinked(): bool
    {
        return filled($this->google_id);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return filled($this->two_factor_secret) && $this->two_factor_confirmed_at !== null;
    }

    public function avatarUrl(): ?string
    {
        if (! $this->avatar_path) {
            return null;
        }

        $version = substr(hash('sha256', $this->avatar_path), 0, 12);

        return "/api/profile/avatar?v={$version}";
    }

    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    public function terms(): HasMany
    {
        return $this->hasMany(OjtTerm::class);
    }

    public function calendarOverrides(): HasMany
    {
        return $this->hasMany(CalendarOverride::class);
    }

    public function policies(): HasMany
    {
        return $this->hasMany(OjtPolicy::class);
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new QueuedVerifyEmail);
    }

    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $this->notify(new QueuedResetPassword((string) $token));
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(UserReview::class);
    }
}
