<?php

namespace App\Services;

use App\Models\City;
use App\Models\Club;
use App\Models\Court;
use App\Models\Review;
use App\Models\Sport;
use App\Support\BookingSummary;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CatalogService
{
    public function referenceData(): array
    {
        return [
            'cities' => City::query()->orderBy('name')->get(['id', 'name']),
            'sports' => Sport::query()->orderBy('name')->get(['id', 'name', 'min_players', 'max_players']),
            'clubs' => Club::query()
                ->where('status', 'published')
                ->whereHas('courts', fn (Builder $courts) => $courts->where('is_active', true))
                ->orderBy('name')
                ->get(['id', 'name', 'city_id']),
        ];
    }

    public function home(): array
    {
        $popularClubs = Club::query()
            ->where('status', 'published')
            ->whereHas('courts', fn (Builder $courts) => $courts->where('is_active', true))
            ->with('city')
            ->withCount([
                'courts as bookings_count' => fn (Builder $courts) => $courts
                    ->join('bookings', 'bookings.court_id', '=', 'courts.id')
                    ->where('bookings.status', 'confirmed'),
            ])
            ->orderByDesc('bookings_count')
            ->limit(4)
            ->get()
            ->map(fn (Club $club) => [
                'id' => $club->id,
                'name' => $club->name,
                'city' => $club->city->name,
                'bookings_count' => $club->bookings_count,
            ]);

        return [
            'popular_clubs' => $popularClubs,
            'new_clubs' => Club::query()
                ->where('status', 'published')
                ->whereHas('courts', fn (Builder $courts) => $courts->where('is_active', true))
                ->with('city')
                ->where('created_at', '>=', now()->subMonth())
                ->latest()
                ->limit(4)
                ->get()
                ->map(fn (Club $club) => [
                    'id' => $club->id,
                    'name' => $club->name,
                    'city' => $club->city->name,
                ]),
            'promoted_courts' => $this->withClubRatings(Court::query()
                ->whereNotNull('promo_percent')
                ->where('is_active', true)
                ->whereHas('club', fn (Builder $clubs) => $clubs->where('status', 'published'))
                ->with(['club.city', 'sport'])
                ->withCount('reviews')
                ->withAvg('reviews', 'rating'))
                ->latest()
                ->limit(6)
                ->get()
                ->map(fn (Court $court) => BookingSummary::court($court)),
        ];
    }

    public function publishedCourtQuery(): Builder
    {
        return Court::query()
            ->select('courts.*')
            ->leftJoin('clubs', 'clubs.id', '=', 'courts.club_id')
            ->leftJoin('cities', 'cities.id', '=', 'clubs.city_id')
            ->whereNull('clubs.deleted_at')
            ->where('clubs.status', 'published')
            ->where('courts.is_active', true)
            ->with(['club.city', 'sport']);
    }

    public function courts(array $filters, SlotService $slots): LengthAwarePaginator
    {
        $slotPrice = '(courts.price_per_hour * courts.slot_duration / 60.0)';
        $query = $this->publishedCourtQuery()
            ->withCount(['bookings as bookings_count' => fn (Builder $bookings) => $bookings->where('status', 'confirmed')])
            ->withCount('reviews')
            ->withAvg('reviews', 'rating');
        $this->withClubRatings($query);

        if (! empty($filters['q'])) {
            $term = $filters['q'];
            $query->where(function (Builder $courts) use ($term): void {
                $courts->where('courts.name', 'like', "%{$term}%")
                    ->orWhereHas('club', fn (Builder $clubs) => $clubs
                        ->where('clubs.name', 'like', "%{$term}%")
                        ->orWhereHas('city', fn (Builder $cities) => $cities->where('cities.name', 'like', "%{$term}%")))
                    ->orWhereHas('sport', fn (Builder $sports) => $sports->where('sports.name', 'like', "%{$term}%"));
            });
        }

        $query
            ->when(isset($filters['city']), fn (Builder $courts) => $courts->whereHas('club', fn (Builder $clubs) => $clubs->where('city_id', $filters['city'])))
            ->when(isset($filters['sport']), fn (Builder $courts) => $courts->where('sport_id', $filters['sport']))
            ->when(isset($filters['club']), fn (Builder $courts) => $courts->where('club_id', $filters['club']))
            ->when(isset($filters['surface']), fn (Builder $courts) => $courts->where('surface', $filters['surface']))
            ->when(isset($filters['min_price']), fn (Builder $courts) => $courts->whereRaw("{$slotPrice} >= CAST(? AS DECIMAL(10,3))", [$filters['min_price']]))
            ->when(isset($filters['max_price']), fn (Builder $courts) => $courts->whereRaw("{$slotPrice} <= CAST(? AS DECIMAL(10,3))", [$filters['max_price']]))
            ->when(! empty($filters['indoor']), fn (Builder $courts) => $courts->where('is_indoor', true))
            ->when(! empty($filters['promo']), fn (Builder $courts) => $courts->whereNotNull('promo_percent'));

        if (! empty($filters['available'])) {
            $this->filterByAvailability($query, (string) $filters['date'], $slots);
        }

        $sortColumns = [
            'name' => 'courts.name',
            'price' => DB::raw($slotPrice),
            'rating' => 'reviews_avg_rating',
            'popular' => 'bookings_count',
            'city' => 'cities.name',
        ];
        $sort = $filters['sort'] ?? 'popular';

        return $query
            ->orderBy($sortColumns[$sort], $filters['direction'] ?? 'desc')
            ->orderBy('courts.id')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Court $court) => BookingSummary::court($court));
    }

    public function courtDetails(Court $court, string $date, ?int $ignoreBookingId, SlotService $slots): array
    {
        $court = $this->withClubRatings(Court::query()->whereKey($court->id))
            ->with(['club.city', 'sport'])
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->firstOrFail();

        $reviews = $court->reviews()
            ->with('booking.user:id,name')
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (Review $review) => [
                'rating' => $review->rating,
                'comment' => $review->comment,
                'author' => $review->booking->user?->name ?? $review->booking->customer_name,
                'created_at' => $review->created_at->toDateString(),
                'owner_reply' => $review->owner_reply,
                'owner_replied_at' => $review->owner_replied_at?->toISOString(),
            ]);

        $week = collect(range(0, 6))->map(function (int $offset) use ($court, $slots, $ignoreBookingId): array {
            $day = today()->addDays($offset);

            return [
                'date' => $day->toDateString(),
                'label' => $day->translatedFormat('D j M'),
                'slots' => $slots->slotsFor($court, $day, includeUnavailable: false, ignoreBookingId: $ignoreBookingId)->values(),
            ];
        });

        return [
            'court' => BookingSummary::court($court),
            'date' => $date,
            'slots' => $slots->slotsFor($court, $date, includeUnavailable: false, ignoreBookingId: $ignoreBookingId)->values(),
            'week' => $week,
            'reviews' => $reviews,
        ];
    }

    public function filterByAvailability(Builder $query, string $date, SlotService $slots): void
    {
        $courtIds = (clone $query)->get(['courts.id'])
            ->filter(fn (Court $court) => $slots->hasAvailableSlot($court, $date))
            ->pluck('id');

        $query->whereIn('courts.id', $courtIds);
    }

    private function withClubRatings(Builder $query): Builder
    {
        $average = Review::query()
            ->join('bookings as rating_bookings', 'reviews.booking_id', '=', 'rating_bookings.id')
            ->join('courts as rating_courts', 'rating_bookings.court_id', '=', 'rating_courts.id')
            ->whereColumn('rating_courts.club_id', 'courts.club_id')
            ->selectRaw('ROUND(AVG(reviews.rating), 1)');
        $count = Review::query()
            ->join('bookings as rating_bookings', 'reviews.booking_id', '=', 'rating_bookings.id')
            ->join('courts as rating_courts', 'rating_bookings.court_id', '=', 'rating_courts.id')
            ->whereColumn('rating_courts.club_id', 'courts.club_id')
            ->selectRaw('COUNT(reviews.id)');

        return $query->addSelect([
            'club_rating_average' => $average,
            'club_reviews_count' => $count,
        ]);
    }
}
