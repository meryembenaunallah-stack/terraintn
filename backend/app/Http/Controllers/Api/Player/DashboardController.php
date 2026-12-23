<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Club;
use App\Models\User;
use App\Services\SlotService;
use App\Support\BookingSummary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class DashboardController extends Controller
{
    /** Retourne les statistiques, prochains matchs, favoris et avis à rédiger du joueur. */
    public function dashboard(Request $request, SlotService $slots): JsonResponse
    {
        /** @var User $player */
        $player = $request->user();
        $today = today();
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();

        $nextBooking = Booking::query()
            ->with(['court.club.city', 'court.sport', 'review', 'players', 'user'])
            ->withCount('players')
            ->where('user_id', $player->id)
            ->where('status', 'confirmed')
            ->where(function (Builder $dates): void {
                $dates->whereDate('date', '>', today())
                    ->orWhere(function (Builder $today): void {
                        $today->whereDate('date', today())
                            ->where('start_time', '>', now()->format('H:i:s'));
                    });
            })
            ->orderBy('date')
            ->orderBy('start_time')
            ->first();

        $completedThisMonth = fn (): Builder => Booking::query()
            ->where('status', 'confirmed')
            ->whereBetween('date', [$monthStart, $today->toDateString()])
            ->where(function (Builder $dates): void {
                $dates->whereDate('date', '<', today())
                    ->orWhere(function (Builder $today): void {
                        $today->whereDate('date', today())
                            ->where('end_time', '<=', now()->format('H:i:s'));
                    });
            });

        $playedBookingsCount = $completedThisMonth()
            ->where('user_id', $player->id)
            ->count();
        $joinedMatchesCount = $completedThisMonth()
            ->whereHas('players', fn (Builder $players) => $players->whereKey($player->id))
            ->where('user_id', '!=', $player->id)
            ->count();

        $spentThisMonth = Booking::query()
            ->where('user_id', $player->id)
            ->where('status', 'confirmed')
            ->whereBetween('date', [$monthStart, $monthEnd])
            ->sum('price');

        $upcomingCount = Booking::query()
            ->where('user_id', $player->id)
            ->where('status', 'confirmed')
            ->where(function (Builder $dates): void {
                $dates->whereDate('date', '>', today())
                    ->orWhere(function (Builder $today): void {
                        $today->whereDate('date', today())
                            ->where('start_time', '>', now()->format('H:i:s'));
                    });
            })
            ->count();

        $openMatches = Booking::query()
            ->with(['court.club.city', 'court.sport', 'review', 'players', 'user'])
            ->withCount('players')
            ->where('is_open', true)
            ->where('status', 'confirmed')
            ->where(function (Builder $dates): void {
                $dates->whereDate('date', '>', today())
                    ->orWhere(function (Builder $today): void {
                        $today->whereDate('date', today())
                            ->where('start_time', '>', now()->format('H:i:s'));
                    });
            })
            ->where('user_id', '!=', $player->id)
            ->whereDoesntHave('players', fn (Builder $players) => $players->whereKey($player->id))
            ->whereRaw('bookings.players_needed > (select count(*) from match_players where match_players.booking_id = bookings.id)')
            ->whereHas('court', fn (Builder $courts) => $courts
                ->where('is_active', true)
                ->whereHas('club', function (Builder $clubs) use ($player): void {
                    $clubs->where('status', 'published')
                        ->when($player->default_city_id, fn (Builder $cities) => $cities->where('city_id', $player->default_city_id));
                }))
            ->orderBy('date')
            ->orderBy('start_time')
            ->limit(3)
            ->get()
            ->map(fn (Booking $booking) => BookingSummary::make($booking))
            ->values();

        $reviewsToWriteCount = Booking::query()
            ->where('user_id', $player->id)
            ->where('status', 'confirmed')
            ->where(function (Builder $dates): void {
                $dates->whereDate('date', '<', today())
                    ->orWhere(function (Builder $today): void {
                        $today->whereDate('date', today())
                            ->where('end_time', '<=', now()->format('H:i:s'));
                    });
            })
            ->whereDoesntHave('review')
            ->count();

        $favorites = $player->favoriteClubs()
            ->with([
                'city',
                'courts' => fn ($courts) => $courts->where('is_active', true),
            ])
            ->where('clubs.status', 'published')
            ->orderBy('clubs.name')
            ->get()
            ->map(fn (Club $club) => [
                'id' => $club->id,
                'name' => $club->name,
                'address' => $club->address,
                'city' => $club->city->name,
                'next_free_slot' => $this->nextFreeSlot($club->courts, $slots),
            ])
            ->values();

        return response()->json([
            'next_booking' => $nextBooking ? BookingSummary::make($nextBooking) : null,
            'stats' => [
                'matches_played_this_month' => $playedBookingsCount + $joinedMatchesCount,
                'spent_this_month' => round((float) $spentThisMonth, 3),
                'upcoming_count' => $upcomingCount,
            ],
            'open_matches' => $openMatches,
            'reviews_to_write_count' => $reviewsToWriteCount,
            'favorites' => $favorites,
        ]);
    }

    /** Cherche le premier créneau libre des clubs favoris dans les sept prochains jours. */
    private function nextFreeSlot(Collection $courts, SlotService $slots): ?array
    {
        foreach (range(0, 6) as $dayOffset) {
            $date = today()->addDays($dayOffset);
            $availableSlots = $courts
                ->flatMap(function ($court) use ($date, $slots): array {
                    $slot = $slots->slotsFor($court, $date, includeUnavailable: false)->first();

                    return $slot ? [[
                        'date' => $date->toDateString(),
                        'start_time' => $slot['start_time'],
                        'court_id' => $court->id,
                        'price' => round((float) $slot['price'], 3),
                    ]] : [];
                })
                ->sortBy('start_time')
                ->values();

            if ($availableSlots->isNotEmpty()) {
                return $availableSlots->first();
            }
        }

        return null;
    }
}
