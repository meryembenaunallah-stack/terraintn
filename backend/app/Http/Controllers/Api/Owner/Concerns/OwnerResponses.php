<?php

namespace App\Http\Controllers\Api\Owner\Concerns;

use App\Models\Club;
use App\Models\Court;
use App\Models\Review;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

trait OwnerResponses
{
    private function hasUpcomingBookings(Relation $query, ?string $relation = null): bool
    {
        $constraint = fn (Builder $bookings) => $bookings
            ->where('status', 'confirmed')
            ->where(function (Builder $future): void {
                $future->whereDate('date', '>', today())
                    ->orWhere(function (Builder $today): void {
                        $today->whereDate('date', today())
                            ->where('start_time', '>', now()->format('H:i:s'));
                    });
            });

        return ($relation ? $query->whereHas($relation, $constraint) : $query->where($constraint))->exists();
    }

    private function clubSummary(Club $club): array
    {
        return [
            'id' => $club->id,
            'name' => $club->name,
            'status' => $club->status,
            'city_id' => $club->city_id,
            'city' => $club->city?->name,
            'address' => $club->address,
            'description' => $club->description,
            'phone' => $club->phone,
            'logo_url' => $club->logo_path ? url(Storage::disk('public')->url($club->logo_path)) : null,
            'photos' => $club->relationLoaded('photos')
                ? $club->photos->map(fn ($photo) => [
                    'id' => $photo->id,
                    'url' => url(Storage::disk('public')->url($photo->path)),
                ])->values()
                : [],
            'amenities' => $club->amenities ?? [],
            'opening_days' => $club->opening_days ?? [],
            'opening_hours' => $club->opening_hours ?? ['open' => '08:00', 'close' => '22:00'],
            'cancellation_hours' => $club->cancellation_hours,
            'default_payment_mode' => $club->default_payment_mode,
            'allow_open_matches' => (bool) $club->allow_open_matches,
            'courts_count' => $club->courts_count ?? 0,
            'active_courts_count' => $club->active_courts_count ?? 0,
            'profile_completion' => $club->profileCompletionPercent(),
            'rating_average' => $club->rating_average === null ? null : round((float) $club->rating_average, 1),
            'reviews_count' => (int) ($club->reviews_count ?? 0),
        ];
    }

    private function courtSummary(Court $court): array
    {
        return [
            'id' => $court->id,
            'club_id' => $court->club_id,
            'name' => $court->name,
            'sport_id' => $court->sport_id,
            'sport' => [
                'id' => $court->sport->id,
                'name' => $court->sport->name,
                'min_players' => $court->sport->min_players,
                'max_players' => $court->sport->max_players,
            ],
            'surface' => $court->surface,
            'price_per_hour' => (float) $court->price_per_hour,
            'is_indoor' => $court->is_indoor,
            'has_lighting' => $court->has_lighting,
            'has_parking' => $court->has_parking,
            'is_active' => $court->is_active,
            'open_time' => substr((string) $court->open_time, 0, 5),
            'close_time' => substr((string) $court->close_time, 0, 5),
            'slot_duration' => $court->slot_duration,
            'promo_percent' => $court->promo_percent,
            'promo_from' => $court->promo_from ? substr((string) $court->promo_from, 0, 5) : null,
            'promo_to' => $court->promo_to ? substr((string) $court->promo_to, 0, 5) : null,
            'payment_mode' => $court->payment_mode,
            'photo_url' => $court->photo_path ? Storage::disk('public')->url($court->photo_path) : null,
            'bookings_count' => $court->bookings_count ?? 0,
            'rating_average' => $court->reviews_avg_rating === null ? null : round((float) $court->reviews_avg_rating, 1),
            'reviews_count' => (int) ($court->reviews_count ?? 0),
            'club' => [
                'id' => $court->club->id,
                'name' => $court->club->name,
                'city' => $court->club->city->name,
            ],
        ];
    }

    private function clubRating(Club $club): array
    {
        $row = $this->clubRatingRows($club->owner_id, collect([$club->id]))->first();

        return [
            'average' => $row?->average === null ? null : round((float) $row->average, 1),
            'count' => (int) ($row->count ?? 0),
        ];
    }

    private function clubRatingRows(int $ownerId, Collection $clubIds): Collection
    {
        if ($clubIds->isEmpty()) {
            return collect();
        }

        return Review::query()
            ->join('bookings', 'reviews.booking_id', '=', 'bookings.id')
            ->join('courts', 'bookings.court_id', '=', 'courts.id')
            ->join('clubs', 'courts.club_id', '=', 'clubs.id')
            ->where('clubs.owner_id', $ownerId)
            ->whereNull('clubs.deleted_at')
            ->whereIn('clubs.id', $clubIds)
            ->selectRaw('clubs.id as club_id, clubs.name as name, ROUND(AVG(reviews.rating), 1) as average, COUNT(reviews.id) as count')
            ->groupBy('clubs.id', 'clubs.name')
            ->get()
            ->keyBy('club_id');
    }

    private function ownerClubsWithRatings(int $ownerId, ?int $clubId, Collection $ratingRows): Collection
    {
        $clubs = Club::query()
            ->where('owner_id', $ownerId)
            ->when($clubId, fn (Builder $query) => $query->whereKey($clubId))
            ->orderBy('name')
            ->get(['id', 'name']);

        return $clubs->map(function (Club $club) use ($ratingRows): array {
            $row = $ratingRows->get($club->id);
            $distribution = $this->clubRatingDistribution($club->id);

            return [
                'id' => $club->id,
                'name' => $club->name,
                'average' => $row?->average === null ? null : round((float) $row->average, 1),
                'count' => (int) ($row->count ?? 0),
                'distribution' => $distribution,
            ];
        });
    }

    private function clubRatingDistribution(int $clubId): Collection
    {
        $counts = Review::query()
            ->join('bookings', 'reviews.booking_id', '=', 'bookings.id')
            ->join('courts', 'bookings.court_id', '=', 'courts.id')
            ->where('courts.club_id', $clubId)
            ->selectRaw('reviews.rating, COUNT(reviews.id) as count')
            ->groupBy('reviews.rating')
            ->pluck('count', 'rating');

        return collect([5, 4, 3, 2, 1])->mapWithKeys(fn (int $rating) => [$rating => (int) ($counts[$rating] ?? 0)]);
    }

    private function courtRatingRows(int $ownerId, Collection $courtIds): Collection
    {
        if ($courtIds->isEmpty()) {
            return collect();
        }

        return Review::query()
            ->join('bookings', 'reviews.booking_id', '=', 'bookings.id')
            ->join('courts', 'bookings.court_id', '=', 'courts.id')
            ->join('clubs', 'courts.club_id', '=', 'clubs.id')
            ->where('clubs.owner_id', $ownerId)
            ->whereNull('clubs.deleted_at')
            ->whereNull('courts.deleted_at')
            ->whereIn('courts.id', $courtIds)
            ->selectRaw('courts.id as court_id, courts.name as name, ROUND(AVG(reviews.rating), 1) as average, COUNT(reviews.id) as count')
            ->groupBy('courts.id', 'courts.name')
            ->get()
            ->keyBy('court_id');
    }
}
