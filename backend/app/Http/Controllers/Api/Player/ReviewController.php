<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Api\Concerns\ReviewResponses;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewRequest;
use App\Models\Booking;
use App\Models\Review;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewController extends Controller
{
    use ReviewResponses;

    /** Crée un avis après la réservation et notifie le propriétaire du terrain. */
    public function createReview(ReviewRequest $request, Booking $booking, NotificationService $notifications): JsonResponse
    {
        $review = DB::transaction(function () use ($request, $booking, $notifications): Review {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $this->authorize('review', $locked);

            if (! $locked->hasEnded()) {
                throw ValidationException::withMessages([
                    'review' => 'Vous pourrez laisser un avis après la fin de la réservation.',
                ]);
            }

            if ($locked->review()->exists()) {
                throw ValidationException::withMessages([
                    'review' => 'Un avis existe déjà pour cette réservation.',
                ]);
            }

            $review = $locked->review()->create($request->validated());
            $locked->loadMissing('court.club.owner');
            $notifications->notify(
                $locked->court->club->owner,
                'review.created',
                'Nouvel avis reçu',
                "{$request->user()->name} a laissé un avis sur {$locked->court->name}.",
                [
                    'review_id' => $review->id,
                    'court_id' => $locked->court_id,
                    'booking_id' => $locked->id,
                ]
            );

            return $review;
        }, attempts: 3);

        return response()->json(['review' => $this->reviewSummary($review)], 201);
    }

    /** Met à jour un avis existant après vérification des droits du joueur. */
    public function updateReview(ReviewRequest $request, Review $review): JsonResponse
    {
        $this->authorize('update', $review);

        if (! $review->booking->hasEnded()) {
            throw ValidationException::withMessages([
                'review' => 'Cet avis ne peut pas être modifié.',
            ]);
        }

        $review->update($request->validated());

        return response()->json(['review' => $this->reviewSummary($review->refresh())]);
    }

    /** Supprime un avis après vérification des droits du joueur. */
    public function deleteReview(Review $review): JsonResponse
    {
        $this->authorize('delete', $review);
        $review->delete();

        return response()->json(['message' => 'Avis supprimé.']);
    }
}
