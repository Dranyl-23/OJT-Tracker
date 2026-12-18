<?php

namespace App\Policies;

use App\Models\ActivityLog;
use App\Models\User;

class ActivityLogPolicy
{
    public function view(User $user, ActivityLog $log): bool
    {
        return $user->id === $log->user_id;
    }

    public function update(User $user, ActivityLog $log): bool
    {
        return $user->id === $log->user_id;
    }

    public function delete(User $user, ActivityLog $log): bool
    {
        return $user->id === $log->user_id;
    }
}
