<?php

namespace App\Policies;

use App\Models\CalendarOverride;
use App\Models\User;

class CalendarOverridePolicy
{
    public function delete(User $user, CalendarOverride $override): bool
    {
        return $override->user_id === $user->id;
    }
}
