<?php

namespace App\Http\Controllers;

use App\Http\Requests\CourtSearchRequest;
use App\Models\City;
use App\Models\Club;
use App\Models\Court;
use App\Models\Review;
use App\Models\Sport;
use App\Services\CatalogService;
use App\Services\SlotService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CourtController extends Controller
{
    /** Affiche le catalogue des terrains avec filtres, disponibilité et tri. */
    public function index(CourtSearchRequest $request, CatalogService $catalog, SlotService $slots): View
    {
        $filters = $request->validated();
        $courts = $catalog->publishedCourtQuery()
            ->withCount(['bookings as bookings_count' => fn (Builder $query) => $query->where('status', 'confirmed')])
            ->withAvg('reviews as average_rating', 'rating');

        $courts->filter($filters);
        if (! empty($filters['available']) && ! empty($filters['date'])) {
            $catalog->filterByAvailability($courts, $filters['date'], $slots);
        }
        $sortColumns = [
            'price' => DB::raw('(courts.price_per_hour * courts.slot_duration / 60.0)'),
            'name' => 'courts.name',
            'city' => 'cities.name',
            'rating' => 'average_rating',
            'popular' => 'bookings_count',
        ];
        $sort = $filters['sort'] ?? 'name';
        $direction = $filters['direction'] ?? 'asc';

        $results = $courts
            ->orderBy($sortColumns[$sort], $direction)
            ->orderBy('courts.id')
            ->paginate(12)
            ->withQueryString();

        return view('courts.index', [
            'courts' => $results,
            'filters' => $filters,
            'sports' => Sport::orderBy('name')->get(),
            'cities' => City::orderBy('name')->get(),
            'clubs' => Club::query()->where('status', 'published')
                ->whereHas('courts', fn (Builder $query) => $query->where('is_active', true))
                ->orderBy('name')->get(),
        ]);
    }
    /** Affiche un terrain, ses créneaux à venir et les avis associés. */
    public function show(Court $court, SlotService $slots): View
    {
        $court->load(['club.city', 'sport']);
        abort_if($court->club === null || $court->club->trashed() || $court->club->status !== 'published' || ! $court->is_active, 404);
        $days = collect(range(0, 6))->map(function (int $offset) use ($court, $slots): array {
            $date = today()->addDays($offset);

            return [
                'date' => $date,
                'slots' => $slots->slotsFor($court, $date),
            ];
        });

        $reviews = Review::query()
            ->whereHas('booking', fn (Builder $query) => $query->where('court_id', $court->id))
            ->with('booking.user')
            ->latest()
            ->paginate(8);

        $reviewableBooking = null;
        if (auth()->user()?->isPlayer()) {
            $reviewableBooking = auth()->user()->bookings()
                ->where('court_id', $court->id)
                ->where('status', 'confirmed')
                ->whereDoesntHave('review')
                ->orderByDesc('date')
                ->orderByDesc('start_time')
                ->get()
                ->first(fn ($booking) => $booking->hasEnded());
        }

        return view('courts.show', compact('court', 'days', 'reviews', 'reviewableBooking'));
    }

}
