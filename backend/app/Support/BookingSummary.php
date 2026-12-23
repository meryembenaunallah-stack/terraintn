<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Court;
use App\Models\MatchInvitation;
use App\Models\User;
use Carbon\Carbon;

final class BookingSummary
{
    public static function make(Booking $booking, bool $includeContact = false, bool $viaInvite = false): array
    {
        $booking->loadMissing(['court.club.city', 'court.sport', 'user', 'players']);
        $playersCount = $booking->status === 'cancelled'
            ? 0
            : ($booking->players_count ?? ($booking->relationLoaded('players') ? $booking->players->count() : 0));
        $isMatch = $booking->match_mode !== 'solo';
        $playersPresent = $booking->status === 'cancelled'
            ? 0
            : ($isMatch ? max(1, (int) $booking->players_present) : 1);
        $playersNeeded = $booking->status === 'cancelled'
            ? 0
            : ($isMatch ? max(0, (int) $booking->players_needed) : 0);
        $filledPlayers = $playersPresent + $playersCount;
        $totalPlayers = $playersPresent + $playersNeeded;
        $cancellationHours = (int) ($booking->court?->club?->cancellation_hours ?? 24);
        $startsAt = Carbon::parse($booking->date->toDateString().' '.substr((string) $booking->start_time, 0, 8));
        $cancelDeadline = $startsAt->copy()->subHours($cancellationHours);
        $joinDeadline = $startsAt->copy()->subHours((int) config('terrain.match_join_cutoff_hours', 2));
        $confirmDeadline = $startsAt->copy()->subHours((int) config('terrain.match_confirm_deadline_hours', 3));
        $hasJoined = $booking->players->contains('id', auth()->id());
        $isPlayer = auth()->user()?->isPlayer() ?? false;
        $joinOpen = $isPlayer
            && $booking->status === 'confirmed'
            && ($booking->match_mode === 'open' || ($viaInvite && $booking->match_mode === 'closed'))
            && $booking->user_id !== auth()->id()
            && ! $hasJoined
            && $booking->players_needed !== null
            && $playersCount < (int) $booking->players_needed
            && now()->lt($joinDeadline);
        if ($joinOpen && $booking->match_mode === 'closed') {
            $joinOpen = MatchInvitation::query()
                ->where('booking_id', $booking->id)
                ->where('status', 'pending')
                ->where(function ($query) use ($booking): void {
                    $query->where('invitee_id', auth()->id())
                        ->orWhere(function ($unmatched) use ($booking): void {
                            $unmatched->whereNull('invitee_id')
                                ->where('invitee_email', mb_strtolower((string) auth()->user()?->email));
                        });
                })
                ->exists();
        }
        if ($joinOpen) {
            $joinOpen = ! Booking::query()
                ->where('id', '!=', $booking->id)
                ->where('status', 'confirmed')
                ->whereDate('date', $booking->date->toDateString())
                ->where('start_time', '<', $booking->end_time)
                ->where('end_time', '>', $booking->start_time)
                ->where(fn ($query) => $query
                    ->where('user_id', auth()->id())
                    ->orWhereHas('players', fn ($players) => $players->whereKey(auth()->id())))
                ->exists();
        }
        $canChange = $isPlayer
            && $booking->user_id === auth()->id()
            && $booking->status === 'confirmed'
            && $startsAt->isFuture()
            && $startsAt->greaterThanOrEqualTo(now()->copy()->addHours($cancellationHours));

        return [
            'id' => $booking->id,
            'user_id' => $booking->user_id,
            'is_organizer' => $booking->user_id === auth()->id(),
            'has_joined' => $hasJoined,
            'date' => $booking->date->toDateString(),
            'start_time' => substr((string) $booking->start_time, 0, 5),
            'end_time' => substr((string) $booking->end_time, 0, 5),
            'price' => (float) $booking->price,
            'share_per_player' => $booking->share_per_player === null ? null : (float) $booking->share_per_player,
            'match_mode' => $booking->match_mode,
            ...($booking->user_id === auth()->id() && $booking->invite_code !== null
                ? ['invite_code' => $booking->invite_code]
                : []),
            'organizer_share' => $booking->organizer_share === null ? null : (float) $booking->organizer_share,
            'min_players' => $booking->min_players,
            'filled_players' => $filledPlayers,
            'total_players' => $totalPlayers,
            'status' => $booking->status,
            'payment_status' => $booking->payment_status,
            'no_show_at' => $booking->no_show_at?->toISOString(),
            'organizer_paid' => $booking->paid_at !== null && $booking->refunded_at === null,
            'court' => $booking->court ? self::court($booking->court) : null,
            'user' => $booking->relationLoaded('user') && $booking->user
                ? [
                    'id' => $booking->user->id,
                    'name' => $booking->user->name,
                    ...($includeContact ? ['phone' => $booking->user->phone] : []),
                ]
                : null,
            'customer_name' => $booking->customer_name,
            'customer_phone' => $includeContact ? $booking->customer_phone : null,
            'cancelled_by' => $booking->cancelled_by,
            'cancel_reason' => $booking->cancel_reason,
            'source' => $booking->source,
            'payment_ref' => $booking->payment_ref,
            'refunded_at' => $booking->refunded_at?->toISOString(),
            'cancellation_hours' => $cancellationHours,
            'cancel_deadline' => $cancelDeadline->toISOString(),
            'can_cancel' => $canChange,
            'can_move' => $canChange && $playersCount === 0,
            'is_open' => $booking->is_open,
            'players_present' => $isMatch ? $playersPresent : null,
            'players_needed' => $isMatch ? $playersNeeded : null,
            'remaining_players' => $isMatch ? max(0, $playersNeeded - $playersCount) : null,
            'level' => $booking->level,
            'players_count' => $playersCount,
            'players' => $booking->players->map(fn (User $player) => [
                'id' => $player->id,
                'name' => $player->name,
                'payment_status' => $player->pivot->payment_status,
                'amount' => $player->pivot->amount === null ? null : (float) $player->pivot->amount,
            ])->values(),
            'join_open' => $joinOpen,
            'join_deadline' => $joinDeadline->toISOString(),
            'confirm_deadline' => $confirmDeadline->toISOString(),
            'will_be_cancelled_if_not_filled' => $isMatch
                && $booking->status === 'confirmed'
                && $filledPlayers < (int) $booking->min_players,
            'review' => $booking->relationLoaded('review') && $booking->review ? [
                'id' => $booking->review->id,
                'rating' => $booking->review->rating,
                'comment' => $booking->review->comment,
                'created_at' => $booking->review->created_at?->toDateString(),
                'owner_reply' => $booking->review->owner_reply,
                'owner_replied_at' => $booking->review->owner_replied_at?->toISOString(),
            ] : null,
        ];
    }

    public static function court(Court $court): array
    {
        return [
            'id' => $court->id,
            'name' => $court->name,
            'surface' => $court->surface,
            'price_per_hour' => (float) $court->price_per_hour,
            'is_indoor' => $court->is_indoor,
            'has_lighting' => $court->has_lighting,
            'has_parking' => $court->has_parking,
            'open_time' => substr((string) $court->open_time, 0, 5),
            'close_time' => substr((string) $court->close_time, 0, 5),
            'slot_duration' => $court->slot_duration,
            'promo_percent' => $court->promo_percent,
            'payment_mode' => $court->payment_mode,
            'rating' => $court->reviews_avg_rating === null ? null : round((float) $court->reviews_avg_rating, 1),
            'bookings_count' => $court->bookings_count ?? 0,
            'reviews_count' => (int) ($court->reviews_count ?? 0),
            'club' => [
                'id' => $court->club->id,
                'name' => $court->club->name,
                'address' => $court->club->address,
                'city' => $court->club->city->name,
                'allow_open_matches' => (bool) $court->club->allow_open_matches,
                'rating_average' => $court->club_rating_average === null ? null : round((float) $court->club_rating_average, 1),
                'reviews_count' => (int) ($court->club_reviews_count ?? 0),
            ],
            'sport' => [
                'id' => $court->sport->id,
                'name' => $court->sport->name,
                'min_players' => $court->sport->min_players,
                'max_players' => $court->sport->max_players,
            ],
        ];
    }
}
