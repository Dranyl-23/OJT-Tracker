<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'name',
    'code',
    'company',
    'supervisor_name',
    'is_active',
    'archived_at',
])]
class OjtTerm extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'archived_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function policies(): HasMany
    {
        return $this->hasMany(OjtPolicy::class, 'ojt_term_id');
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'ojt_term_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'ojt_term_id');
    }

    public function calendarOverrides(): HasMany
    {
        return $this->hasMany(CalendarOverride::class, 'ojt_term_id');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }
}
