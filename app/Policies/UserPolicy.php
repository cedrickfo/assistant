<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function manageInstructions(User $user, User $owner): bool
    {
        return $user->is($owner);
    }
}
