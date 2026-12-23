<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\OwnerReviewReplyRequest;
use App\Models\Review;
use App\Services\ReviewService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    /** Affiche les avis laissés sur les clubs du propriétaire. */
    public function index(Request $request): View
    {
        $reviews = Review::query()
            ->with(['booking.user', 'booking.court.club', 'booking.court.sport'])
            ->whereHas('booking.court.club', fn ($clubs) => $clubs->where('owner_id', $request->user()->id))
            ->latest()
            ->paginate(12);

        return view('owner.reviews.index', compact('reviews'));
    }

    /** Publie une réponse du propriétaire à un avis reçu. */
    public function reply(OwnerReviewReplyRequest $request, Review $review, ReviewService $service): RedirectResponse
    {
        $service->reply($review, $request->user(), $request->validated('owner_reply'));

        return back()->with('success', 'Réponse publiée.');
    }
}
