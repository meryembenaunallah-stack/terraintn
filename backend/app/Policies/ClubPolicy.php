<?php

namespace App\Policies;

use App\Models\Club;
use App\Models\User;

class ClubPolicy
{
    public function manage(User $user, Club $club): bool
    {
        return $user->isOwner() && $club->owner_id === $user->id;
    }
}
