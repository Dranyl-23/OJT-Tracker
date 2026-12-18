<?php

namespace App\Policies;

use App\Models\AttendanceBreak;
use App\Models\User;

class AttendanceBreakPolicy
{
    public function update(User $user, AttendanceBreak $break): bool
    {
        return $user->id === $break->attendanceRecord()->value('user_id');
    }
}
