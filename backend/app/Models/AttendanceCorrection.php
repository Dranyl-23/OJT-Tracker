<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'attendance_record_id',
    'user_id',
    'requested_by',
    'reason',
    'proposed_time_in_at',
    'proposed_time_out_at',
    'proposed_breaks',
    'original_snapshot',
    'status',
    'reviewed_by',
    'reviewed_at',
    'review_notes',
    'applied_at',
])]
class AttendanceCorrection extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_REJECTED = 'rejected';

    protected function casts(): array
    {
        return [
            'proposed_time_in_at' => 'immutable_datetime',
            'proposed_time_out_at' => 'immutable_datetime',
            'proposed_breaks' => 'array',
            'original_snapshot' => 'array',
            'reviewed_at' => 'immutable_datetime',
            'applied_at' => 'immutable_datetime',
        ];
    }

    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
