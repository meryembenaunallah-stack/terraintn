<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReviewRequest;
use App\Models\Booking;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class ReviewController extends Controller
{
    /** Crée un avis après la fin de la réservation si aucun avis n'existe déjà. */
    public function store(ReviewRequest $request, Booking $booking): RedirectResponse
    {
        $this->authorize('review', $booking);

        if (! $booking->hasEnded()) {
            throw ValidationException::withMessages([
                'review' => 'Vous pourrez laisser un avis après la fin de la réservation.',
            ]);
        }

        if ($booking->review()->exists()) {
            throw ValidationException::withMessages([
                'review' => 'Un avis existe déjà pour cette réservation.',
            ]);
        }

        $booking->review()->create($request->validated());

        return back()->with('success', 'Merci pour votre avis.');
    }

    /** Modifie un avis appartenant au joueur après la fin de la réservation. */
    public function update(ReviewRequest $request, Review $review): RedirectResponse
    {
        $this->authorize('update', $review);

        if (! $review->booking->hasEnded()) {
            throw ValidationException::withMessages([
                'review' => 'Cet avis ne peut pas être modifié.',
            ]);
        }

        $review->update($request->validated());

        return back()->with('success', 'Avis mis à jour.');
    }

    /** Supprime un avis après vérification des droits du joueur. */
    public function destroy(Review $review): RedirectResponse
    {
        $this->authorize('delete', $review);
        $review->delete();

        return back()->with('success', 'Avis supprimé.');
    }
}
