<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Api\Concerns\ReviewResponses;
use App\Http\Controllers\Api\Owner\Concerns\OwnerResponses;
use App\Http\Controllers\Controller;
use App\Http\Requests\OwnerReviewReplyRequest;
use App\Http\Requests\OwnerReviewsRequest;
use App\Models\Review;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ReviewController extends Controller
{
    use OwnerResponses;
    use ReviewResponses;

    /** Retourne les avis des clubs du propriétaire avec leur répartition par note. */
    public function ownerReviews(OwnerReviewsRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $query = Review::query()
            ->whereHas('booking.court.club', fn (Builder $clubs) => $clubs->where('owner_id', $request->user()->id))
            ->when(isset($filters['club']), fn (Builder $query) => $query->whereHas('booking.court', fn (Builder $courts) => $courts->where('club_id', $filters['club'])))
            ->when(isset($filters['court']), fn (Builder $query) => $query->whereHas('booking', fn (Builder $bookings) => $bookings->where('court_id', $filters['court'])));
        $ratingCounts = (clone $query)->selectRaw('rating, COUNT(*) as count')->groupBy('rating')->pluck('count', 'rating');
        $average = (clone $query)->avg('rating');
        $reviews = $query->with([
            'booking.court' => fn ($courts) => $courts
                ->with(['club.city', 'sport'])
                ->withCount('reviews')
                ->withAvg('reviews', 'rating'),
            'booking.user',
        ])
            ->latest()
            ->paginate($filters['per_page'] ?? 12)
            ->through(fn (Review $review) => [
                ...$this->reviewSummary($review),
                'author' => $review->booking->user?->name ?? $review->booking->customer_name ?? 'Client',
                'court' => $review->booking->court ? $this->courtSummary($review->booking->court) : null,
            ]);

        return response()->json([
            'reviews' => $reviews,
            'average_rating' => $average === null ? null : round((float) $average, 1),
            'rating_distribution' => collect(range(1, 5))->mapWithKeys(fn (int $rating) => [$rating => (int) ($ratingCounts[$rating] ?? 0)]),
        ]);
    }

    /** Enregistre la réponse du propriétaire et notifie le joueur ayant laissé l'avis. */
    public function replyToReview(OwnerReviewReplyRequest $request, Review $review, NotificationService $notifications): JsonResponse
    {
        $this->authorize('reply', $review);
        $review = DB::transaction(function () use ($request, $review, $notifications): Review {
            $locked = Review::query()->lockForUpdate()->findOrFail($review->id);
            $this->authorize('reply', $locked);
            $locked->update([
                'owner_reply' => $request->validated('owner_reply'),
                'owner_replied_at' => now(),
            ]);
            $locked->loadMissing('booking.user');
            if ($locked->booking->user) {
                $notifications->notify(
                    $locked->booking->user,
                    'review.replied',
                    'Réponse à votre avis',
                    'Le propriétaire du club a répondu à votre avis.',
                    ['review_id' => $locked->id, 'booking_id' => $locked->booking_id]
                );
            }

            return $locked->refresh();
        }, attempts: 3);

        return response()->json(['review' => $this->reviewSummary($review), 'message' => 'Réponse publiée.']);
    }
}
