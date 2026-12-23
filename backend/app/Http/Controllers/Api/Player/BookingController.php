<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Http\Requests\BookingRequest;
use App\Http\Requests\CancelBookingRequest;
use App\Http\Requests\PlayerBookingsRequest;
use App\Models\Booking;
use App\Models\Court;
use App\Services\BookingService;
use App\Support\BookingSummary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class BookingController extends Controller
{
    /** Déplace une réservation du joueur et retourne les détails mis à jour. */
    public function updateBooking(BookingRequest $request, Booking $booking, BookingService $service): JsonResponse
    {
        $this->authorize('update', $booking);
        $updated = $service->reschedule(
            $booking,
            $request->validated('date'),
            $request->validated('start_time')
        );

        return response()->json([
            'booking' => BookingSummary::make($updated->load(['court.club.city', 'court.sport', 'user', 'players', 'review'])->loadCount('players')),
            'message' => 'Réservation déplacée et prix recalculé.',
        ]);
    }

    /** Annule une réservation du joueur et retourne son nouvel état. */
    public function cancelBooking(CancelBookingRequest $request, Booking $booking, BookingService $service): JsonResponse
    {
        $this->authorize('cancel', $booking);
        $cancelled = $service->cancel($booking, $request->user(), $request->validated('cancel_reason'));

        return response()->json([
            'booking' => BookingSummary::make($cancelled->load(['court.club.city', 'court.sport', 'user', 'players', 'review'])->loadCount('players')),
            'message' => 'Réservation annulée et remboursement fictif effectué.',
        ]);
    }

    /** Retourne les réservations du joueur filtrées et paginées. */
    public function bookings(PlayerBookingsRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $query = $request->user()
            ->bookings()
            ->with(['court.club.city', 'court.sport', 'review', 'players'])
            ->withCount('players');

        $query
            ->when(isset($filters['tab']), function (Builder $bookings) use ($filters): void {
                if ($filters['tab'] === 'cancelled') {
                    $bookings->where('status', 'cancelled');

                    return;
                }

                $bookings->where('status', 'confirmed');
                if ($filters['tab'] === 'upcoming') {
                    $bookings->where(function (Builder $dates): void {
                        $dates->whereDate('date', '>', today())
                            ->orWhere(function (Builder $today): void {
                                $today->whereDate('date', today())
                                    ->where('start_time', '>', now()->format('H:i:s'));
                            });
                    });

                    return;
                }

                $bookings->where(function (Builder $dates): void {
                    $dates->whereDate('date', '<', today())
                        ->orWhere(function (Builder $today): void {
                            $today->whereDate('date', today())
                                ->where('end_time', '<=', now()->format('H:i:s'));
                        });
                });
            })
            ->when(isset($filters['club']), fn (Builder $bookings) => $bookings
                ->whereHas('court', fn (Builder $courts) => $courts->where('club_id', $filters['club'])))
            ->when(isset($filters['sport']), fn (Builder $bookings) => $bookings
                ->whereHas('court', fn (Builder $courts) => $courts->where('sport_id', $filters['sport'])))
            ->when(isset($filters['from']), fn (Builder $bookings) => $bookings->whereDate('date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn (Builder $bookings) => $bookings->whereDate('date', '<=', $filters['to']));

        if (\array_key_exists('reviewable', $filters)) {
            if ($request->boolean('reviewable')) {
                $query->where('status', 'confirmed')
                    ->where(function (Builder $dates): void {
                        $dates->whereDate('date', '<', today())
                            ->orWhere(function (Builder $today): void {
                                $today->whereDate('date', today())
                                    ->where('end_time', '<=', now()->format('H:i:s'));
                            });
                    })
                    ->whereDoesntHave('review');
            } else {
                $query->where(function (Builder $notReviewable): void {
                    $notReviewable->where('status', '!=', 'confirmed')
                        ->orWhereHas('review')
                        ->orWhere(function (Builder $future): void {
                            $future->whereDate('date', '>', today())
                                ->orWhere(function (Builder $today): void {
                                    $today->whereDate('date', today())
                                        ->where('end_time', '>', now()->format('H:i:s'));
                                });
                        });
                });
            }
        }

        $bookings = $query
            ->orderByDesc('date')
            ->orderByDesc('start_time')
            ->paginate($filters['per_page'] ?? 10)
            ->through(fn (Booking $booking) => BookingSummary::make($booking));

        return response()->json($bookings);
    }

    /** Crée une réservation de terrain et retourne ses détails ainsi que son statut de paiement. */
    public function createBooking(BookingRequest $request, BookingService $service): JsonResponse
    {
        abort_unless($request->user()->isPlayer(), 403, 'Seuls les joueurs peuvent réserver un terrain.');

        $court = Court::query()->findOrFail($request->validated('court_id'));
        abort_unless($court->club?->status === 'published' && $court->is_active, 404);
        $matchMode = $request->validated('match_mode') ?? ($request->boolean('is_open') ? 'open' : 'solo');
        $hasMatch = $matchMode !== 'solo';
        $booking = $service->book(
            $court,
            $request->user(),
            $request->validated('date'),
            $request->validated('start_time'),
            $request->boolean('is_open'),
            $hasMatch ? (int) $request->validated('players_present') : null,
            $hasMatch ? (int) $request->validated('players_needed') : null,
            $hasMatch ? $request->validated('level') : null,
            $matchMode,
            $request->validated('min_players') ? (int) $request->validated('min_players') : null
        );

        return response()->json([
            'booking' => BookingSummary::make($booking->load(['court.club.city', 'court.sport', 'user', 'players'])->loadCount('players')),
            'payment_ref' => $booking->payment_ref,
            'message' => match ($booking->payment_status) {
                'unpaid' => 'Réservation confirmée. Paiement à effectuer sur place.',
                'partial' => 'Réservation confirmée. Votre part est payée; les autres joueurs règleront la leur.',
                default => 'Réservation confirmée. Paiement simulé accepté.',
            },
        ], 201);
    }
}
