<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['attendance_record_id', 'break_start_at', 'break_end_at'])]
class AttendanceBreak extends Model
{
    protected function casts(): array
    {
        return [
            'break_start_at' => 'immutable_datetime',
            'break_end_at' => 'immutable_datetime',
        ];
    }

    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class);
    }

    public function isOpen(): bool
    {
        return $this->break_end_at === null;
    }
}
