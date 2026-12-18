<?php

namespace App\Policies;

use App\Models\AttendanceCorrection;
use App\Models\User;

class AttendanceCorrectionPolicy
{
    public function view(User $user, AttendanceCorrection $correction): bool
    {
        return $user->id === $correction->user_id;
    }

    public function update(User $user, AttendanceCorrection $correction): bool
    {
        return $user->id === $correction->user_id;
    }
}
