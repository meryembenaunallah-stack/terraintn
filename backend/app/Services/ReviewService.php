<?php

namespace App\Services;

use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewService
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function reply(Review $review, User $owner, string $reply): Review
    {
        return DB::transaction(function () use ($review, $owner, $reply): Review {
            $locked = Review::query()->lockForUpdate()->findOrFail($review->id);
            abort_unless(
                $owner->isOwner()
                    && $locked->booking?->court?->club?->owner_id === $owner->id,
                403
            );

            $reply = trim($reply);
            if ($reply === '') {
                throw ValidationException::withMessages([
                    'owner_reply' => 'La réponse ne peut pas être vide.',
                ]);
            }

            $locked->update([
                'owner_reply' => $reply,
                'owner_replied_at' => now(),
            ]);
            $locked->loadMissing('booking.user');
            if ($locked->booking->user) {
                $this->notifications->notify(
                    $locked->booking->user,
                    'review.replied',
                    'Réponse à votre avis',
                    'Le propriétaire du club a répondu à votre avis.',
                    ['review_id' => $locked->id, 'booking_id' => $locked->booking_id]
                );
            }

            return $locked->refresh();
        }, attempts: 3);
    }
}
