<?php

namespace App\Policies;

use App\Models\OjtTerm;
use App\Models\User;

class OjtTermPolicy
{
    public function view(User $user, OjtTerm $term): bool
    {
        return $term->user_id === $user->id;
    }

    public function update(User $user, OjtTerm $term): bool
    {
        return $term->user_id === $user->id;
    }
}
