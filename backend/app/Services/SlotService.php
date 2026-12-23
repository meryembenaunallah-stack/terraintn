<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Court;
use App\Models\CourtBlock;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class SlotService
{
    public const MINIMUM_BOOKING_NOTICE_HOURS = 24;

    public function slotsFor(
        Court $court,
        string|CarbonInterface $date,
        bool $includeUnavailable = true,
        ?int $ignoreBookingId = null,
        int $minimumLeadHours = self::MINIMUM_BOOKING_NOTICE_HOURS
    ): Collection {
        if (! $court->is_active) {
            return collect();
        }

        $day = Carbon::parse($date)->startOfDay();
        $bookings = Booking::query()
            ->where('court_id', $court->id)
            ->whereDate('date', $day->toDateString())
            ->blocksSlot()
            ->when($ignoreBookingId !== null, fn ($query) => $query->whereKeyNot($ignoreBookingId))
            ->get(['court_id', 'start_time', 'end_time']);
        $blocks = CourtBlock::query()
            ->where('court_id', $court->id)
            ->whereDate('date', $day->toDateString())
            ->get(['start_time', 'end_time']);

        return $this->buildSlots(
            $court,
            $day,
            $bookings,
            $blocks,
            $includeUnavailable,
            now()->addHours($minimumLeadHours)
        );
    }

    /**
     * @param Collection<int, Court> $courts
     * @return array<int, array{date: string, start_time: string, court_id: int, price: float}>
     */
    public function nextAvailableSlotsByClub(Collection $courts): array
    {
        $courts = $courts->filter(fn (Court $court) => $court->is_active)->values();
        $unresolvedClubIds = $courts->pluck('club_id')->unique()->values();
        $nextSlots = [];

        foreach (range(0, 6) as $dayOffset) {
            $day = today()->addDays($dayOffset);
            if ($unresolvedClubIds->isEmpty()) {
                break;
            }

            $dayCourts = $courts->whereIn('club_id', $unresolvedClubIds);
            $courtIds = $dayCourts->pluck('id');
            $bookings = Booking::query()
                ->whereIn('court_id', $courtIds)
                ->whereDate('date', $day->toDateString())
                ->blocksSlot()
                ->get(['court_id', 'start_time', 'end_time'])
                ->groupBy('court_id');
            $blocks = CourtBlock::query()
                ->whereIn('court_id', $courtIds)
                ->whereDate('date', $day->toDateString())
                ->get(['court_id', 'start_time', 'end_time'])
                ->groupBy('court_id');
            $candidates = [];

            foreach ($dayCourts as $court) {
                $slot = $this->buildSlots(
                    $court,
                    $day,
                    $bookings->get($court->id, collect()),
                    $blocks->get($court->id, collect()),
                    false,
                    now()->addHours(self::MINIMUM_BOOKING_NOTICE_HOURS),
                )->first();

                if ($slot === null) {
                    continue;
                }

                $candidate = [
                    'date' => $day->toDateString(),
                    'start_time' => $slot['start_time'],
                    'court_id' => $court->id,
                    'price' => $slot['price'],
                ];
                $current = $candidates[$court->club_id] ?? null;
                if ($current === null || $candidate['start_time'] < $current['start_time']) {
                    $candidates[$court->club_id] = $candidate;
                }
            }

            foreach ($candidates as $clubId => $candidate) {
                $nextSlots[$clubId] = $candidate;
            }

            $unresolvedClubIds = $unresolvedClubIds->reject(
                fn ($clubId) => array_key_exists($clubId, $nextSlots)
            )->values();
        }

        return $nextSlots;
    }

    private function buildSlots(
        Court $court,
        Carbon $day,
        Collection $bookings,
        Collection $blocks,
        bool $includeUnavailable,
        CarbonInterface $minimumStart
    ): Collection {
        $slots = collect();
        $opening = $day->copy()->setTimeFromTimeString((string) $court->open_time);
        $closing = $day->copy()->setTimeFromTimeString((string) $court->close_time);

        for ($start = $opening->copy(); $start->copy()->addMinutes($court->slot_duration)->lte($closing); $start->addMinutes($court->slot_duration)) {
            $end = $start->copy()->addMinutes($court->slot_duration);
            $startTime = $start->format('H:i:s');
            $endTime = $end->format('H:i:s');
            $startsBeforeMinimumNotice = $start->lt($minimumStart);
            $isPast = $day->lt(today())
                || ($day->isToday() && $start->lte(now()));
            $isBooked = $bookings->contains(fn ($booking) => $booking->start_time < $endTime && $booking->end_time > $startTime);
            $isBlocked = $blocks->contains(fn ($block) => $block->start_time < $endTime && $block->end_time > $startTime);

            $slot = [
                'start_time' => $start->format('H:i'),
                'end_time' => $end->format('H:i'),
                'available' => ! $isPast && ! $startsBeforeMinimumNotice && ! $isBooked && ! $isBlocked,
                'regular_price' => $this->regularPrice($court),
                'discount' => $this->discountFor($court, $startTime),
                'price' => $this->priceFor($court, $startTime),
            ];

            if ($includeUnavailable || $slot['available']) {
                $slots->push($slot);
            }
        }

        return $slots;
    }

    public function findAvailableSlot(
        Court $court,
        string|CarbonInterface $date,
        string $startTime,
        ?int $ignoreBookingId = null,
        int $minimumLeadHours = self::MINIMUM_BOOKING_NOTICE_HOURS
    ): ?array {
        return $this->slotsFor(
            $court,
            $date,
            includeUnavailable: true,
            ignoreBookingId: $ignoreBookingId,
            minimumLeadHours: $minimumLeadHours
        )
            ->first(fn (array $slot) => $slot['start_time'] === substr($startTime, 0, 5) && $slot['available']);
    }

    public function startsBeforeMinimumNotice(
        string|CarbonInterface $date,
        string $startTime,
        int $minimumLeadHours = self::MINIMUM_BOOKING_NOTICE_HOURS
    ): bool {
        $startsAt = Carbon::parse($date)->setTimeFromTimeString($startTime);

        return $startsAt->lt(now()->addHours($minimumLeadHours));
    }

    public function hasAvailableSlot(Court $court, string|CarbonInterface $date): bool
    {
        return $this->slotsFor($court, $date, includeUnavailable: false)->isNotEmpty();
    }

    public function regularPrice(Court $court): float
    {
        return round((float) $court->price_per_hour * ($court->slot_duration / 60), 3);
    }

    public function discountFor(Court $court, string $startTime): float
    {
        if (
            $court->promo_percent === null
            || $court->promo_from === null
            || $court->promo_to === null
            || $startTime < $court->promo_from
            || $startTime >= $court->promo_to
        ) {
            return 0.0;
        }

        return round($this->regularPrice($court) * $court->promo_percent / 100, 3);
    }

    public function priceFor(Court $court, string $startTime): float
    {
        return round($this->regularPrice($court) - $this->discountFor($court, $startTime), 3);
    }
}
