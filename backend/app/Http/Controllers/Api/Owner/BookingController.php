<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Api\Owner\Concerns\OwnerResponses;
use App\Http\Controllers\Controller;
use App\Http\Requests\OwnerBookingsRequest;
use App\Http\Requests\OwnerWalkInBookingRequest;
use App\Models\Booking;
use App\Models\Court;
use App\Models\User;
use App\Services\BookingService;
use App\Services\MatchService;
use App\Support\BookingSummary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    use OwnerResponses;

    /** Retourne les réservations des clubs du propriétaire selon les filtres transmis. */
    public function ownerBookings(OwnerBookingsRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $bookings = Booking::query()
            ->with(['court.club.city', 'court.sport', 'review', 'user', 'players'])
            ->withCount('players')
            ->whereHas('court.club', fn (Builder $clubs) => $clubs->where('owner_id', $request->user()->id))
            ->when(isset($filters['booking']), fn (Builder $query) => $query->whereKey($filters['booking']))
            ->when(isset($filters['court']), fn (Builder $query) => $query->where('court_id', $filters['court']))
            ->when(isset($filters['date']), fn (Builder $query) => $query->whereDate('date', $filters['date']))
            ->when(isset($filters['from']), fn (Builder $query) => $query->whereDate('date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $query) => $query->whereDate('date', '<=', $filters['to']))
            ->when(isset($filters['club']), fn (Builder $query) => $query->whereHas('court', fn (Builder $courts) => $courts->where('club_id', $filters['club'])))
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(isset($filters['q']), function (Builder $query) use ($filters): void {
                $term = $filters['q'];
                $query->where(function (Builder $search) use ($term): void {
                    $search->where('customer_name', 'like', "%{$term}%")
                        ->orWhere('customer_phone', 'like', "%{$term}%")
                        ->orWhereHas('user', fn (Builder $user) => $user
                            ->where('name', 'like', "%{$term}%")
                            ->orWhere('phone', 'like', "%{$term}%"));
                });
            })
            ->orderByDesc('date')
            ->orderByDesc('start_time')
            ->paginate($filters['per_page'] ?? 12)
            ->through(fn (Booking $booking) => BookingSummary::make($booking, true));

        return response()->json($bookings);
    }

    /** Enregistre le paiement d'une réservation et retourne sa représentation actualisée. */
    public function markOwnerBookingPaid(Request $request, Booking $booking, BookingService $service): JsonResponse
    {
        $this->authorize('manageOwnerBooking', $booking);
        $paid = $service->markPaid($booking, $request->user());

        return response()->json([
            'booking' => BookingSummary::make($paid->load(['court.club.city', 'court.sport', 'user', 'players'])->loadCount('players'), true),
            'message' => 'Paiement simulé enregistré.',
        ]);
    }

    /** Enregistre le paiement d'un joueur pour le match et retourne la réservation actualisée. */
    public function markOwnerMatchPlayerPaid(Request $request, Booking $booking, User $player, MatchService $service): JsonResponse
    {
        $this->authorize('manageOwnerBooking', $booking);
        $updated = $service->markPlayerPaid($booking, $request->user(), $player);

        return response()->json([
            'booking' => BookingSummary::make($updated->load(['court.club.city', 'court.sport', 'user', 'players'])->loadCount('players'), true),
            'message' => 'Paiement du joueur enregistré.',
        ]);
    }

    /** Signale l'absence du client pour une réservation gérée par le propriétaire. */
    public function markOwnerBookingNoShow(Request $request, Booking $booking, BookingService $service): JsonResponse
    {
        $this->authorize('manageOwnerBooking', $booking);
        $noShow = $service->markNoShow($booking, $request->user());

        return response()->json([
            'booking' => BookingSummary::make($noShow->load(['court.club.city', 'court.sport', 'user', 'players'])->loadCount('players'), true),
            'message' => 'Absence du client enregistrée.',
        ]);
    }

    /** Crée une réservation sur place pour un client sans compte joueur. */
    public function createOwnerBooking(OwnerWalkInBookingRequest $request, BookingService $service): JsonResponse
    {
        $court = Court::query()->findOrFail($request->validated('court_id'));
        $this->authorize('manage', $court);
        $booking = $service->bookWalkIn(
            $court,
            $request->user(),
            $request->validated('date'),
            $request->validated('start_time'),
            $request->validated('customer_name'),
            $request->validated('customer_phone')
        );

        return response()->json([
            'booking' => BookingSummary::make($booking->load(['court.club.city', 'court.sport', 'user', 'players'])->loadCount('players'), true),
            'message' => 'Réservation sur place enregistrée.',
        ], 201);
    }
}
