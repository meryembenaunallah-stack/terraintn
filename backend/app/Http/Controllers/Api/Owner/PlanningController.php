<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Api\Owner\Concerns\OwnerResponses;
use App\Http\Controllers\Controller;
use App\Http\Requests\OwnerPlanningRequest;
use App\Models\Booking;
use App\Models\Court;
use App\Models\CourtBlock;
use App\Models\User;
use App\Services\SlotService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class PlanningController extends Controller
{
    use OwnerResponses;

    /** Retourne le planning journalier des terrains avec créneaux, réservations et blocages. */
    public function ownerPlanning(OwnerPlanningRequest $request, SlotService $slots): JsonResponse
    {
        $filters = $request->validated();
        $courts = Court::query()
            ->whereHas('club', fn (Builder $clubs) => $clubs->where('owner_id', $request->user()->id))
            ->when(isset($filters['club']), fn (Builder $query) => $query->whereHas('club', fn (Builder $clubs) => $clubs->whereKey($filters['club'])))
            ->with([
                'club.city',
                'sport',
                'blocks' => fn ($blocks) => $blocks->whereDate('date', $filters['date']),
                'bookings' => fn ($bookings) => $bookings
                    ->whereDate('date', $filters['date'])
                    ->blocksSlot()
                    ->with(['user', 'players'])
                    ->withCount('players'),
            ])
            ->orderBy('club_id')
            ->orderBy('name')
            ->get();

        $planning = $courts->map(function (Court $court) use ($filters, $slots): array {
            $daySlots = $slots->slotsFor($court, $filters['date'], minimumLeadHours: 0);

            return [
                'id' => $court->id,
                'name' => $court->name,
                'club' => ['id' => $court->club->id, 'name' => $court->club->name],
                'sport' => $court->sport->name,
                'is_active' => $court->is_active,
                'slots' => $daySlots->map(function (array $slot) use ($court, $filters): array {
                    $start = $slot['start_time'].':00';
                    $end = $slot['end_time'].':00';
                    $block = $court->blocks->first(
                        fn (CourtBlock $item) => substr((string) $item->start_time, 0, 5) === $slot['start_time']
                    );
                    $booking = $court->bookings->first(
                        fn (Booking $item) => substr((string) $item->start_time, 0, 5) === $slot['start_time']
                    );
                    $isPast = Carbon::parse($filters['date'])->lt(today())
                        || ($filters['date'] === today()->toDateString() && $slot['start_time'] <= now()->format('H:i'));
                    $state = $isPast
                        ? 'past'
                        : ($block ? 'blocked' : (
                            $booking?->match_mode === 'open'
                                ? 'match_open'
                                : ($booking?->match_mode === 'closed' ? 'match_closed' : ($booking ? 'booked' : 'free'))
                        ));

                    return [
                        ...$slot,
                        'state' => $state,
                        'block' => $block ? ['id' => $block->id, 'reason' => $block->reason] : null,
                        'booking' => $booking ? [
                            'id' => $booking->id,
                            'status' => $booking->status,
                            'start_time' => substr((string) $booking->start_time, 0, 5),
                            'end_time' => substr((string) $booking->end_time, 0, 5),
                            'player' => $booking->customer_name ?? $booking->user?->name ?? 'Client',
                            'phone' => $booking->customer_phone ?? $booking->user?->phone,
                            'price' => (float) $booking->price,
                            'source' => $booking->source,
                            'match_mode' => $booking->match_mode,
                            'is_open' => $booking->is_open,
                            'players_count' => $booking->players_count,
                            'players_needed' => $booking->players_needed,
                            'players_present' => $booking->players_present,
                            'filled_players' => $booking->match_mode === 'solo' ? null : (int) $booking->players_present + (int) $booking->players_count,
                            'total_players' => $booking->match_mode === 'solo' ? null : (int) $booking->players_present + (int) $booking->players_needed,
                            'players' => $booking->players->map(fn (User $player) => [
                                'id' => $player->id,
                                'name' => $player->name,
                                'payment_status' => $player->pivot->payment_status,
                                'amount' => $player->pivot->amount === null ? null : (float) $player->pivot->amount,
                            ])->values(),
                            'payment_status' => $booking->payment_status,
                        ] : null,
                    ];
                }),
            ];
        });

        return response()->json(['date' => $filters['date'], 'courts' => $planning]);
    }
}
