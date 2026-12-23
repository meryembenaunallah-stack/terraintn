<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

class BookingPolicy
{
    public function view(User $user, Booking $booking): bool
    {
        return $booking->user_id === $user->id
            || ($user->isOwner() && $booking->court?->club?->owner_id === $user->id);
    }

    public function update(User $user, Booking $booking): bool
    {
        return $user->isPlayer() && $booking->user_id === $user->id;
    }

    public function cancel(User $user, Booking $booking): bool
    {
        return ($user->isPlayer() && $booking->user_id === $user->id)
            || ($user->isOwner() && $booking->court?->club?->owner_id === $user->id);
    }

    public function manageOwnerBooking(User $user, Booking $booking): bool
    {
        return $user->isOwner() && $booking->court?->club?->owner_id === $user->id;
    }

    public function manageMatch(User $user, Booking $booking): bool
    {
        return $user->isPlayer() && $booking->user_id === $user->id;
    }

    public function review(User $user, Booking $booking): bool
    {
        return $user->isPlayer() && $booking->user_id === $user->id;
    }
}
