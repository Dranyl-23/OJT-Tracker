<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'ojt_term_id',
    'ojt_policy_id',
    'attendance_date',
    'time_in_at',
    'time_out_at',
    'status',
    'gross_minutes',
    'break_minutes',
    'net_minutes',
    'rendered_minutes',
    'regular_minutes',
    'overtime_minutes',
    'is_late',
    'is_self_corrected',
    'verification_status',
    'remarks',
    'reminder_sent_at',
])]
class AttendanceRecord extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_COMPLETED = 'completed';

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date:Y-m-d',
            'time_in_at' => 'immutable_datetime',
            'time_out_at' => 'immutable_datetime',
            'gross_minutes' => 'integer',
            'break_minutes' => 'integer',
            'net_minutes' => 'integer',
            'rendered_minutes' => 'integer',
            'regular_minutes' => 'integer',
            'overtime_minutes' => 'integer',
            'is_late' => 'boolean',
            'is_self_corrected' => 'boolean',
            'verified_at' => 'immutable_datetime',
            'reminder_sent_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(OjtTerm::class, 'ojt_term_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(OjtPolicy::class, 'ojt_policy_id');
    }

    public function breaks(): HasMany
    {
        return $this->hasMany(AttendanceBreak::class)->orderBy('break_start_at');
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(AttendanceCorrection::class)->latest('id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function verificationRequest(): BelongsTo
    {
        return $this->belongsTo(DtrVerificationRequest::class, 'dtr_verification_request_id');
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }
}
