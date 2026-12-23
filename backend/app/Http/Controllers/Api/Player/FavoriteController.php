<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Models\Club;
use App\Models\Court;
use App\Services\SlotService;
use App\Support\BookingSummary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class FavoriteController extends Controller
{
    /** Retourne les clubs favoris, leurs terrains, leurs notes et les prochains créneaux libres. */
    public function favorites(Request $request, SlotService $slots): JsonResponse
    {
        abort_unless($request->user()->isPlayer(), 403, 'Les favoris sont réservés aux joueurs.');

        $favorites = $request->user()
            ->favoriteClubs()
            ->with([
                'city',
                'courts' => function ($courts): void {
                    $courts
                        ->where('is_active', true)
                        ->with(['club.city', 'sport'])
                        ->withCount(['bookings as bookings_count' => fn (Builder $bookings) => $bookings->where('status', 'confirmed')])
                        ->withCount('reviews')
                        ->withAvg('reviews', 'rating');
                },
            ])
            ->where('clubs.status', 'published')
            ->whereHas('courts', fn ($courts) => $courts->where('is_active', true))
            ->orderBy('clubs.name')
            ->get();
        $nextSlots = $slots->nextAvailableSlotsByClub(
            $favorites->flatMap(fn (Club $club) => $club->courts)->values()
        );

        $favorites = $favorites->map(function (Club $club) use ($nextSlots): array {
            $reviewsCount = (int) $club->courts->sum('reviews_count');
            $ratingTotal = $club->courts->sum(
                fn (Court $court) => (float) ($court->reviews_avg_rating ?? 0) * (int) $court->reviews_count
            );

            return [
                'id' => $club->id,
                'name' => $club->name,
                'address' => $club->address,
                'city' => $club->city->name,
                'logo_url' => $club->logo_path ? url(Storage::disk('public')->url($club->logo_path)) : null,
                'cover_url' => $club->cover_path ? url(Storage::disk('public')->url($club->cover_path)) : null,
                'rating_average' => $reviewsCount > 0 ? round($ratingTotal / $reviewsCount, 1) : null,
                'reviews_count' => $reviewsCount,
                'sports' => $club->courts->pluck('sport.name')->filter()->unique()->values(),
                'next_free_slot' => $nextSlots[$club->id] ?? null,
                'courts' => $club->courts->map(fn (Court $court) => $this->courtSummary($court)),
            ];
        });

        return response()->json(['favorites' => $favorites]);
    }

    /** Ajoute un club publié aux favoris puis retourne la liste actualisée. */
    public function addFavorite(Request $request, Club $club, SlotService $slots): JsonResponse
    {
        abort_unless($request->user()->isPlayer(), 403, 'Les favoris sont réservés aux joueurs.');
        abort_unless($club->status === 'published' && $club->courts()->where('is_active', true)->exists(), 404);
        $request->user()->favoriteClubs()->syncWithoutDetaching([$club->id]);

        return $this->favorites($request, $slots);
    }

    /** Retire un club des favoris puis retourne la liste actualisée. */
    public function removeFavorite(Request $request, Club $club, SlotService $slots): JsonResponse
    {
        abort_unless($request->user()->isPlayer(), 403, 'Les favoris sont réservés aux joueurs.');
        $request->user()->favoriteClubs()->detach($club->id);

        return $this->favorites($request, $slots);
    }

    /** Formate les informations d'un terrain pour la réponse de l'API. */
    private function courtSummary(Court $court): array
    {
        return BookingSummary::court($court);
    }
}
