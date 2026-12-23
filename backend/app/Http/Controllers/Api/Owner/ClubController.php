<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Api\Owner\Concerns\OwnerResponses;
use App\Http\Controllers\Controller;
use App\Http\Requests\ClubRequest;
use App\Models\Club;
use App\Services\ClubService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ClubController extends Controller
{
    use OwnerResponses;

    /** Retourne les clubs du propriétaire avec leur résumé et leurs notes. */
    public function ownerClubs(Request $request): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $clubs = $request->user()->clubs()
            ->with(['city', 'photos'])
            ->withCount([
                'courts',
                'photos',
                'courts as active_courts_count' => fn (Builder $courts) => $courts->where('is_active', true),
            ])
            ->orderBy('name')
            ->get()
            ->map(function (Club $club): array {
                $rating = $this->clubRating($club);
                $club->setAttribute('rating_average', $rating['average']);
                $club->setAttribute('reviews_count', $rating['count']);

                return $this->clubSummary($club);
            });

        return response()->json(['data' => $clubs]);
    }

    /** Crée un brouillon de club et retourne son résumé. */
    public function createClub(ClubRequest $request, ClubService $service): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $club = $service->createDraft($request->user(), $request->validated())->load('city')->loadCount('courts');

        return response()->json(['club' => $this->clubSummary($club), 'message' => 'Club créé.'], 201);
    }

    /** Met à jour un club géré par le propriétaire et retourne son résumé. */
    public function updateClub(ClubRequest $request, Club $club): JsonResponse
    {
        $this->authorize('manage', $club);
        $club->update($request->validated());

        return response()->json(['club' => $this->clubSummary($club->load('city')->loadCount('courts')), 'message' => 'Club mis à jour.']);
    }

    /** Supprime un club s'il n'a pas de réservation confirmée à venir. */
    public function deleteClub(Club $club): JsonResponse
    {
        $this->authorize('manage', $club);

        if ($this->hasUpcomingBookings($club->courts(), 'bookings')) {
            throw ValidationException::withMessages([
                'club' => 'Un club avec des réservations à venir ne peut pas être supprimé.',
            ]);
        }

        $club->delete();

        return response()->json(['message' => 'Club supprimé.']);
    }
}
