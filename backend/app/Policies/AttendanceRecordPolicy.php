<?php

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;

class AttendanceRecordPolicy
{
    public function view(User $user, AttendanceRecord $record): bool
    {
        return $user->id === $record->user_id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, AttendanceRecord $record): bool
    {
        return $user->id === $record->user_id;
    }

    public function delete(User $user, AttendanceRecord $record): bool
    {
        return false;
    }
}
