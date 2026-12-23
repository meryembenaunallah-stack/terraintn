<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Api\Owner\Concerns\OwnerResponses;
use App\Http\Controllers\Controller;
use App\Http\Requests\OwnerDashboardRequest;
use App\Models\Booking;
use App\Models\Club;
use App\Models\Court;
use App\Models\CourtBlock;
use App\Models\Review;
use App\Support\BookingSummary;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    use OwnerResponses;

    /** Calcule les indicateurs, avis et réservations du tableau de bord propriétaire. */
    public function ownerDashboard(OwnerDashboardRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $from = $filters['from'] ?? today()->startOfMonth()->toDateString();
        $to = $filters['to'] ?? today()->toDateString();
        $courts = Court::query()
            ->whereHas('club', fn (Builder $clubs) => $clubs->where('owner_id', $request->user()->id))
            ->when(isset($filters['club']), fn (Builder $query) => $query->whereHas('club', fn (Builder $clubs) => $clubs->whereKey($filters['club'])))
            ->with(['club.city', 'sport', 'blocks' => fn ($blocks) => $blocks
                ->whereDate('date', '>=', $from)
                ->whereDate('date', '<=', $to)])
            ->get();
        $courtIds = $courts->modelKeys();
        $bookings = Booking::query()
            ->whereIn('court_id', $courtIds)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->with(['court.club.city', 'court.sport', 'user', 'players'])
            ->withCount('players')
            ->get();
        $confirmed = $bookings->where('status', 'confirmed');
        $cancelledCount = $bookings->where('status', 'cancelled')->count();
        $totalMinutes = 0;
        foreach (CarbonPeriod::create($from, $to) as $day) {
            foreach ($courts as $court) {
                $opening = Carbon::parse($day->toDateString().' '.$court->open_time);
                $closing = Carbon::parse($day->toDateString().' '.$court->close_time);
                $totalMinutes += max(0, $opening->diffInMinutes($closing, false));
            }
        }
        $totalMinutes -= $courts->sum(fn (Court $court) => $court->blocks->sum(
            fn (CourtBlock $block) => Carbon::parse($block->start_time)->diffInMinutes(Carbon::parse($block->end_time), false)
        ));
        $bookedMinutes = $confirmed->sum(
            fn (Booking $booking) => Carbon::parse($booking->start_time)->diffInMinutes(Carbon::parse($booking->end_time), false)
        );
        $clubIds = Club::query()
            ->where('owner_id', $request->user()->id)
            ->when(isset($filters['club']), fn (Builder $query) => $query->whereKey($filters['club']))
            ->pluck('id');
        $ratingClubRows = $this->clubRatingRows($request->user()->id, $clubIds);
        $ratingClubs = $this->ownerClubsWithRatings($request->user()->id, $filters['club'] ?? null, $ratingClubRows);
        $courtRatingRows = $this->courtRatingRows($request->user()->id, collect($courtIds));
        $ratingCourts = $courts->map(fn (Court $court): array => [
            'id' => $court->id,
            'club_id' => $court->club_id,
            'name' => $court->name,
            'average' => $courtRatingRows->get($court->id)?->average === null
                ? null
                : round((float) $courtRatingRows->get($court->id)->average, 1),
            'count' => (int) ($courtRatingRows->get($court->id)->count ?? 0),
        ])->values();
        $dailySeries = collect(CarbonPeriod::create($from, $to))->map(function (Carbon $day) use ($bookings): array {
            $dailyBookings = $bookings
                ->filter(fn (Booking $booking) => $booking->date->toDateString() === $day->toDateString());
            $confirmedDailyBookings = $dailyBookings->where('status', 'confirmed');

            return [
                'date' => $day->toDateString(),
                'revenue' => round((float) $confirmedDailyBookings
                    ->where('payment_status', 'paid')
                    ->sum('price'), 3),
                'bookings_count' => $confirmedDailyBookings->count(),
            ];
        })->values();
        $todayAgenda = Booking::query()
            ->whereIn('court_id', $courtIds)
            ->whereDate('date', today())
            ->where('status', 'confirmed')
            ->with(['court.club.city', 'court.sport', 'user', 'players'])
            ->withCount('players')
            ->orderBy('start_time')
            ->get()
            ->map(fn (Booking $booking) => BookingSummary::make($booking, true));
        $unansweredReviewsCount = Review::query()
            ->whereNull('owner_reply')
            ->whereHas('booking', fn (Builder $bookings) => $bookings->whereIn('court_id', $courtIds))
            ->count();
        $newBookingsCount = Booking::query()
            ->whereIn('court_id', $courtIds)
            ->where('created_at', '>=', now()->subDay())
            ->count();
        $recentBookings = Booking::query()
            ->whereIn('court_id', $courtIds)
            ->with(['court.club.city', 'court.sport', 'user', 'players'])
            ->withCount('players')
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (Booking $booking) => BookingSummary::make($booking, true));
        $now = now();
        $matchDeadline = $now->copy()->addDay();
        $matchesToFillCount = Booking::query()
            ->whereIn('court_id', $courtIds)
            ->where('status', 'confirmed')
            ->whereIn('match_mode', ['open', 'closed'])
            ->whereRaw('bookings.players_needed > (select count(*) from match_players where match_players.booking_id = bookings.id)')
            ->where(function (Builder $window) use ($now, $matchDeadline): void {
                $window->where(function (Builder $today) use ($now): void {
                    $today->whereDate('date', $now->toDateString())
                        ->where('start_time', '>', $now->format('H:i:s'));
                })->orWhere(function (Builder $future) use ($now, $matchDeadline): void {
                    $future->whereDate('date', '>', $now->toDateString())
                        ->where(function (Builder $beforeDeadline) use ($matchDeadline): void {
                            $beforeDeadline->whereDate('date', '<', $matchDeadline->toDateString())
                                ->orWhere(function (Builder $onDeadlineDate) use ($matchDeadline): void {
                                    $onDeadlineDate->whereDate('date', $matchDeadline->toDateString())
                                        ->where('start_time', '<', $matchDeadline->format('H:i:s'));
                                });
                        });
                });
            })
            ->count();

        return response()->json([
            'revenue' => round((float) $confirmed->where('payment_status', 'paid')->sum('price'), 3),
            'bookings_count' => $confirmed->count(),
            'occupancy_rate' => $totalMinutes > 0 ? round(min(100, $bookedMinutes / $totalMinutes * 100), 1) : 0,
            'cancellation_rate' => $bookings->isNotEmpty() ? round($cancelledCount / $bookings->count() * 100, 1) : 0,
            'ratings' => [
                'club' => isset($filters['club']) ? $ratingClubs->first() : null,
                'clubs' => isset($filters['club']) ? [] : $ratingClubs->values(),
                'courts' => $ratingCourts,
            ],
            'open_matches_count' => Booking::query()
                ->whereIn('court_id', $courtIds)
                ->where('is_open', true)
                ->where('status', 'confirmed')
                ->whereDate('date', '>=', today())
                ->count(),
            'matches_to_fill_count' => $matchesToFillCount,
            'daily_series' => $dailySeries,
            'today_agenda' => $todayAgenda,
            'new_bookings_count' => $newBookingsCount,
            'recent_bookings' => $recentBookings,
            'unanswered_reviews_count' => $unansweredReviewsCount,
        ]);
    }
}
