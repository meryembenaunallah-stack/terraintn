<?php

namespace App\Policies;

use App\Models\Club;
use App\Models\Court;
use App\Models\User;

class CourtPolicy
{
    public function manage(User $user, Court $court): bool
    {
        return $user->isOwner() && $court->club?->owner_id === $user->id;
    }

    public function create(User $user, Club $club): bool
    {
        return $user->isOwner() && $club->owner_id === $user->id;
    }
}
