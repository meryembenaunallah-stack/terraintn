<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Api\Owner\Concerns\OwnerResponses;
use App\Http\Controllers\Controller;
use App\Http\Requests\CourtBlockRequest;
use App\Http\Requests\CourtRequest;
use App\Http\Requests\OwnerCourtActiveRequest;
use App\Http\Requests\OwnerCourtBlockDeleteRequest;
use App\Http\Requests\OwnerCourtPhotoRequest;
use App\Models\Club;
use App\Models\Court;
use App\Models\CourtBlock;
use App\Models\Sport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CourtController extends Controller
{
    use OwnerResponses;

    /** Retourne les terrains du club et la liste des sports disponibles. */
    public function ownerCourts(Request $request, Club $club): JsonResponse
    {
        $this->authorize('manage', $club);
        $courts = $club->courts()
            ->with(['club.city', 'sport'])
            ->withCount(['bookings', 'reviews'])
            ->withAvg('reviews', 'rating')
            ->orderBy('name')
            ->get()
            ->map(fn (Court $court) => $this->courtSummary($court));

        return response()->json([
            'courts' => ['data' => $courts],
            'sports' => Sport::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Crée un terrain dans le club et retourne ses informations. */
    public function createCourt(CourtRequest $request, Club $club): JsonResponse
    {
        $this->authorize('create', [Court::class, $club]);
        $court = $club->courts()->create($request->validated())->load(['club.city', 'sport'])->loadCount('bookings');

        return response()->json(['court' => $this->courtSummary($court), 'message' => 'Terrain créé.'], 201);
    }

    /** Met à jour un terrain si les changements d'horaires sont compatibles avec les réservations. */
    public function updateCourt(CourtRequest $request, Club $club, Court $court): JsonResponse
    {
        $this->authorize('manage', $court);
        abort_unless($court->club_id === $club->id, 404);
        $validated = $request->validated();
        $scheduleChanged = $validated['open_time'] !== substr((string) $court->open_time, 0, 5)
            || $validated['close_time'] !== substr((string) $court->close_time, 0, 5)
            || (int) $validated['slot_duration'] !== (int) $court->slot_duration;

        if ($scheduleChanged && $this->hasUpcomingBookings($court->bookings())) {
            throw ValidationException::withMessages([
                'court' => 'Les horaires et la durée ne peuvent pas changer tant qu’il existe des réservations à venir.',
            ]);
        }

        $court->update($validated);

        return response()->json([
            'court' => $this->courtSummary($court->refresh()->load(['club.city', 'sport'])->loadCount('bookings')),
            'message' => 'Terrain mis à jour.',
        ]);
    }

    /** Remplace la photo d'un terrain et nettoie l'ancien fichier après sauvegarde. */
    public function uploadCourtPhoto(OwnerCourtPhotoRequest $request, Club $club, Court $court): JsonResponse
    {
        $this->authorize('manage', $court);
        abort_unless($court->club_id === $club->id, 404);
        $path = $request->file('photo')->store("courts/{$court->id}", 'public');
        if ($path === false) {
            throw new \RuntimeException('Impossible d’enregistrer la photo sur le disque public.');
        }

        $previousPath = $court->photo_path;
        try {
            $court->update(['photo_path' => $path]);
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($path);
            throw $exception;
        }

        if ($previousPath && ! Storage::disk('public')->delete($previousPath)) {
            throw new \RuntimeException('La nouvelle photo est enregistrée, mais l’ancienne n’a pas pu être supprimée.');
        }

        return response()->json([
            'court' => $this->courtSummary($court->refresh()->load(['club.city', 'sport'])->loadCount('bookings')),
            'message' => 'Photo du terrain mise à jour.',
        ]);
    }

    /** Supprime un terrain qui n'a pas de réservation confirmée à venir. */
    public function deleteCourt(Club $club, Court $court): JsonResponse
    {
        $this->authorize('manage', $court);
        abort_unless($court->club_id === $club->id, 404);

        if ($this->hasUpcomingBookings($court->bookings())) {
            throw ValidationException::withMessages([
                'court' => 'Un terrain avec des réservations à venir ne peut pas être supprimé.',
            ]);
        }

        $court->delete();

        return response()->json(['message' => 'Terrain supprimé.']);
    }

    /** Bloque un créneau libre du terrain après vérification des horaires et conflits. */
    public function createCourtBlock(CourtBlockRequest $request, Court $court): JsonResponse
    {
        $this->authorize('manage', $court);
        $details = $request->validated();
        $block = DB::transaction(function () use ($court, $details): CourtBlock {
            $lockedCourt = Court::query()->lockForUpdate()->findOrFail($court->id);
            abort_unless(
                $details['start_time'] >= substr((string) $lockedCourt->open_time, 0, 5)
                && $details['end_time'] <= substr((string) $lockedCourt->close_time, 0, 5),
                422,
                'Le blocage doit rester dans les heures d’ouverture du terrain.'
            );

            $overlapsBooking = $lockedCourt->bookings()
                ->whereDate('date', $details['date'])
                ->blocksSlot()
                ->where('start_time', '<', $details['end_time'])
                ->where('end_time', '>', $details['start_time'])
                ->exists();
            if ($overlapsBooking) {
                throw ValidationException::withMessages([
                    'start_time' => 'Une réservation confirmée chevauche ce blocage.',
                ]);
            }

            return $lockedCourt->blocks()->create($details);
        }, attempts: 3);

        return response()->json(['block' => $block, 'message' => 'Créneau bloqué.'], 201);
    }

    /** Supprime un blocage en verrouillant le terrain et le blocage en base. */
    public function deleteCourtBlock(Court $court, CourtBlock $block): JsonResponse
    {
        $this->authorize('manage', $court);
        abort_unless($block->court_id === $court->id, 404);

        DB::transaction(function () use ($court, $block): void {
            Court::query()->lockForUpdate()->findOrFail($court->id);
            CourtBlock::query()->lockForUpdate()->findOrFail($block->id)->delete();
        }, attempts: 3);

        return response()->json(['message' => 'Blocage supprimé.']);
    }

    /** Supprime un blocage identifié dans les données de la requête. */
    public function deleteCourtBlockById(OwnerCourtBlockDeleteRequest $request, Court $court): JsonResponse
    {
        $this->authorize('manage', $court);
        $block = $court->blocks()->findOrFail($request->validated('block_id'));

        DB::transaction(function () use ($court, $block): void {
            Court::query()->lockForUpdate()->findOrFail($court->id);
            CourtBlock::query()->lockForUpdate()->findOrFail($block->id)->delete();
        }, attempts: 3);

        return response()->json(['message' => 'Blocage supprimé.']);
    }

    /** Active ou désactive un terrain après vérification des réservations à venir. */
    public function updateCourtActive(
        OwnerCourtActiveRequest $request,
        Club $club,
        Court $court
    ): JsonResponse {
        $this->authorize('manage', $court);
        abort_unless($court->club_id === $club->id, 404);
        $isActive = $request->boolean('is_active');

        $court = DB::transaction(function () use ($request, $club, $court, $isActive): Court {
            $lockedCourt = Court::query()->lockForUpdate()->findOrFail($court->id);
            abort_unless($lockedCourt->club_id === $club->id, 404);
            abort_unless($lockedCourt->club()->where('owner_id', $request->user()->id)->exists(), 403);

            if (! $isActive && $lockedCourt->is_active && $this->hasUpcomingBookings($lockedCourt->bookings())) {
                throw ValidationException::withMessages([
                    'is_active' => 'Un terrain avec des réservations confirmées à venir ne peut pas être désactivé.',
                ]);
            }

            $lockedCourt->update(['is_active' => $isActive]);

            return $lockedCourt->refresh()->load(['club.city', 'sport'])->loadCount('bookings');
        }, attempts: 3);

        return response()->json([
            'court' => $this->courtSummary($court),
            'message' => $isActive ? 'Terrain activé.' : 'Terrain désactivé.',
        ]);
    }
}
