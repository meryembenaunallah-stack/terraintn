<?php

namespace App\Policies;

use App\Models\Review;
use App\Models\User;

class ReviewPolicy
{
    public function update(User $user, Review $review): bool
    {
        return $review->booking?->user_id === $user->id && $user->isPlayer();
    }

    public function delete(User $user, Review $review): bool
    {
        return $review->booking?->user_id === $user->id && $user->isPlayer();
    }

    public function reply(User $user, Review $review): bool
    {
        return $user->isOwner()
            && $review->booking?->court?->club?->owner_id === $user->id;
    }
}
