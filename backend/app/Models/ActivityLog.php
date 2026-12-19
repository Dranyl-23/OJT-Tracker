<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'ojt_term_id',
    'attendance_record_id',
    'log_date',
    'title',
    'description',
    'duration_minutes',
])]
class ActivityLog extends Model
{
    protected function casts(): array
    {
        return [
            'log_date' => 'date:Y-m-d',
            'duration_minutes' => 'integer',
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

    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class);
    }
}
