<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Court;
use App\Models\User;
use App\Services\Payments\PaymentGateway;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function __construct(
        private readonly SlotService $slots,
        private readonly NotificationService $notifications,
        private readonly MatchService $matches,
        private readonly PaymentGateway $payments
    ) {}

    public function book(
        Court $court,
        User $user,
        string $date,
        string $startTime,
        bool $isOpen = false,
        ?int $playersPresent = null,
        ?int $playersNeeded = null,
        ?string $level = null,
        ?string $matchMode = null,
        ?int $minPlayers = null
    ): Booking {
        return DB::transaction(function () use (
            $court,
            $user,
            $date,
            $startTime,
            $isOpen,
            $playersPresent,
            $playersNeeded,
            $level,
            $matchMode,
            $minPlayers
        ): Booking {
            $lockedCourt = Court::query()->lockForUpdate()->findOrFail($court->id);
            if ($this->slots->startsBeforeMinimumNotice($date, $startTime)) {
                throw ValidationException::withMessages([
                    'start_time' => 'Une réservation doit être effectuée au moins 24 heures à l’avance.',
                ]);
            }
            $slot = $this->slots->findAvailableSlot($lockedCourt, $date, $startTime);

            if ($slot === null) {
                throw ValidationException::withMessages([
                    'start_time' => 'Ce créneau est déjà pris ou n’est pas disponible.',
                ]);
            }

            $resolvedMode = $matchMode ?? ($isOpen ? 'open' : 'solo');
            if ($isOpen && $resolvedMode === 'solo') {
                $resolvedMode = 'open';
            }
            $matchConfiguration = null;
            if ($resolvedMode !== 'solo') {
                if ($playersPresent === null || $playersNeeded === null || $level === null) {
                    throw ValidationException::withMessages([
                        'players_needed' => 'La composition du match doit être renseignée.',
                    ]);
                }
                $matchConfiguration = $this->matches->prepareConfiguration(
                    $lockedCourt,
                    $playersPresent,
                    $playersNeeded,
                    $level,
                    $resolvedMode,
                    $minPlayers,
                    (float) $slot['price']
                );
            }

            $paymentRef = Str::upper(Str::random(12));
            $paidAt = $lockedCourt->payment_mode === 'on_site' ? null : now();
            $paymentStatus = $lockedCourt->payment_mode === 'on_site' ? 'unpaid' : 'paid';
            if ($matchConfiguration !== null && $lockedCourt->payment_mode !== 'on_site') {
                $paymentRef = $this->payments->charge(
                    $user,
                    (float) $matchConfiguration['organizer_share'],
                    'BOOKING-'.Str::upper(Str::random(16))
                );
                $paymentStatus = 'partial';
            }

            $attributes = [
                'court_id' => $lockedCourt->id,
                'date' => $date,
                'start_time' => $slot['start_time'],
                'end_time' => $slot['end_time'],
                'price' => $slot['price'],
                'status' => 'confirmed',
                'payment_ref' => $paymentRef,
                'paid_at' => $paidAt,
                'payment_status' => $paymentStatus,
                'is_open' => $resolvedMode === 'open',
                'players_present' => $matchConfiguration['players_present'] ?? null,
                'players_needed' => $matchConfiguration['players_needed'] ?? null,
                'level' => $matchConfiguration['level'] ?? null,
                'match_mode' => $matchConfiguration['match_mode'] ?? 'solo',
                'invite_code' => $matchConfiguration['invite_code'] ?? null,
                'share_per_player' => $matchConfiguration['share_per_player'] ?? null,
                'organizer_share' => $matchConfiguration['organizer_share'] ?? null,
                'min_players' => $matchConfiguration['min_players'] ?? null,
            ];
            $booking = $user->bookings()->create($attributes);

            $this->notifications->notify(
                $lockedCourt->club()->firstOrFail()->owner,
                'booking.created',
                'Nouvelle réservation',
                "{$user->name} a réservé {$lockedCourt->name} le ".Carbon::parse($date)->format('d/m/Y').' à '.substr($slot['start_time'], 0, 5).'.',
                ['booking_id' => $booking->id]
            );

            return $booking;
        }, attempts: 3);
    }

    public function bookWalkIn(
        Court $court,
        User $owner,
        string $date,
        string $startTime,
        string $customerName,
        string $customerPhone
    ): Booking {
        return DB::transaction(function () use ($court, $owner, $date, $startTime, $customerName, $customerPhone): Booking {
            $lockedCourt = Court::query()->lockForUpdate()->findOrFail($court->id);
            abort_unless($owner->isOwner() && $lockedCourt->club()->where('owner_id', $owner->id)->exists(), 403);
            $slot = $this->slots->findAvailableSlot($lockedCourt, $date, $startTime, minimumLeadHours: 0);

            if ($slot === null) {
                throw ValidationException::withMessages([
                    'start_time' => 'Ce créneau est déjà pris ou n’est pas disponible.',
                ]);
            }

            return $lockedCourt->bookings()->create([
                'user_id' => null,
                'date' => $date,
                'start_time' => $slot['start_time'],
                'end_time' => $slot['end_time'],
                'price' => $slot['price'],
                'status' => 'confirmed',
                'payment_status' => 'unpaid',
                'source' => 'walk_in',
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'payment_ref' => null,
                'paid_at' => null,
            ]);
        }, attempts: 3);
    }

    public function cancel(Booking $booking, User $actor, ?string $reason = null): Booking
    {
        return DB::transaction(function () use ($booking, $actor, $reason): Booking {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if ($actor->isOwner() && blank($reason)) {
                throw ValidationException::withMessages([
                    'cancel_reason' => 'Le motif est obligatoire pour une annulation par le club.',
                ]);
            }

            if ($locked->status !== 'confirmed' || ! $this->startsInFuture($locked)) {
                throw ValidationException::withMessages([
                    'booking' => 'Seules les réservations confirmées à venir peuvent être annulées.',
                ]);
            }

            $cancellationHours = (int) $locked->court()->with('club')->firstOrFail()->club->cancellation_hours;
            if ($actor->isPlayer() && $this->startsAt($locked)->lt(now()->addHours($cancellationHours))) {
                throw ValidationException::withMessages([
                    'booking' => "L’annulation par un joueur est possible jusqu’à {$cancellationHours} heures avant le début.",
                ]);
            }

            $registeredPlayers = $locked->players()->get();
            $locked->loadMissing(['court.club.owner', 'user']);
            $matchRefunded = false;

            if ($locked->match_mode !== 'solo') {
                foreach ($registeredPlayers as $registeredPlayer) {
                    if ($registeredPlayer->pivot->payment_status === 'paid' && $registeredPlayer->pivot->payment_ref) {
                        $this->payments->refund($registeredPlayer->pivot->payment_ref, (float) $registeredPlayer->pivot->amount);
                        $matchRefunded = true;
                        DB::table('match_players')
                            ->where('booking_id', $locked->id)
                            ->where('user_id', $registeredPlayer->id)
                            ->update(['payment_status' => 'refunded', 'refunded_at' => now()]);
                    }
                }
                if (
                    $locked->paid_at
                    && $locked->court->payment_mode !== 'on_site'
                    && $locked->payment_ref
                ) {
                    $this->payments->refund($locked->payment_ref, (float) $locked->organizer_share);
                    $matchRefunded = true;
                }
            } elseif (
                $locked->paid_at
                && $locked->payment_status === 'paid'
                && $locked->payment_ref
                && $locked->court->payment_mode !== 'on_site'
            ) {
                $this->payments->refund($locked->payment_ref, (float) $locked->price);
                $matchRefunded = true;
            }

            $locked->update([
                'status' => 'cancelled',
                'cancelled_by' => $actor->isOwner() ? 'owner' : 'player',
                'cancel_reason' => $reason,
                'match_mode' => $locked->match_mode === 'solo' ? 'solo' : 'closed',
                'is_open' => false,
                'players_needed' => null,
                'level' => null,
                'cancelled_at' => now(),
                'refunded_at' => ($locked->paid_at || $matchRefunded) ? now() : null,
                'payment_status' => $locked->match_mode !== 'solo'
                    ? 'unpaid'
                    : (($locked->paid_at || $matchRefunded) ? 'refunded' : $locked->payment_status),
            ]);

            if ($actor->isPlayer()) {
                $owner = $locked->court->club->owner;
                $this->notifications->notify(
                    $owner,
                    'booking.cancelled',
                    'Réservation annulée',
                    "{$actor->name} a annulé une réservation pour {$locked->court->name}.",
                    ['booking_id' => $locked->id]
                );
                foreach ($registeredPlayers as $player) {
                    $this->notifications->notify(
                        $player,
                        'booking.cancelled',
                        'Match annulé par l’organisateur',
                        "L’organisateur a annulé le match sur {$locked->court->name}.",
                        ['booking_id' => $locked->id]
                    );
                }
            } else {
                if ($locked->user) {
                    $this->notifications->notify(
                        $locked->user,
                        'booking.cancelled',
                        'Réservation annulée par le club',
                        "Le club a annulé votre réservation. Motif : {$reason}",
                        ['booking_id' => $locked->id, 'cancel_reason' => $reason]
                    );
                }

                foreach ($registeredPlayers->filter(
                    fn (User $player) => $locked->user_id === null || $player->id !== $locked->user_id
                ) as $player) {
                    $this->notifications->notify(
                        $player,
                        'booking.cancelled',
                        $actor->isPlayer() ? 'Match annulé par l’organisateur' : 'Match annulé par le club',
                        $actor->isPlayer()
                            ? "L’organisateur a annulé le match sur {$locked->court->name}."
                            : "Le club a annulé le match sur {$locked->court->name}. Motif : {$reason}",
                        ['booking_id' => $locked->id, 'cancel_reason' => $reason]
                    );
                }
            }

            return $locked->refresh();
        }, attempts: 3);
    }

    public function reschedule(Booking $booking, string $date, string $startTime): Booking
    {
        return DB::transaction(function () use ($booking, $date, $startTime): Booking {
            $lockedCourt = Court::query()->lockForUpdate()->findOrFail($booking->court_id);
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $lockedCourt->loadMissing('club');
            $cancellationHours = (int) $lockedCourt->club->cancellation_hours;

            if (
                $locked->status !== 'confirmed'
                || ! $this->startsInFuture($locked)
                || $this->startsAt($locked)->lt(now()->addHours($cancellationHours))
            ) {
                throw ValidationException::withMessages([
                    'booking' => "Le déplacement est possible jusqu’à {$cancellationHours} heures avant le début.",
                ]);
            }

            if ($locked->players()->exists()) {
                throw ValidationException::withMessages([
                    'booking' => 'Cette réservation ne peut pas être déplacée après l’inscription de joueurs au match.',
                ]);
            }

            if ($this->slots->startsBeforeMinimumNotice($date, $startTime)) {
                throw ValidationException::withMessages([
                    'start_time' => 'Un déplacement doit être effectué au moins 24 heures avant le nouveau créneau.',
                ]);
            }
            $slot = $this->slots->findAvailableSlot($lockedCourt, $date, $startTime, $locked->id);

            if ($slot === null) {
                throw ValidationException::withMessages([
                    'start_time' => 'Ce créneau est déjà pris ou n’est pas disponible.',
                ]);
            }

            $locked->loadMissing(['court', 'user']);
            $paymentAttributes = $this->soloPaymentAttributes($locked, $locked->user, (float) $slot['price']);
            $locked->update(array_merge([
                'date' => $date,
                'start_time' => $slot['start_time'],
                'end_time' => $slot['end_time'],
                'match_mode' => 'solo',
                'is_open' => false,
                'invite_code' => null,
                'players_present' => null,
                'players_needed' => null,
                'share_per_player' => null,
                'organizer_share' => null,
                'min_players' => null,
                'level' => null,
            ], $paymentAttributes));

            $locked->loadMissing(['court.club.owner', 'user']);
            $this->notifications->notify(
                $locked->court->club->owner,
                'booking.rescheduled',
                'Réservation déplacée',
                "{$locked->user?->name} a déplacé sa réservation sur {$locked->court->name} au ".Carbon::parse($date)->format('d/m/Y').' à '.substr($slot['start_time'], 0, 5).'.',
                ['booking_id' => $locked->id]
            );

            return $locked->refresh();
        }, attempts: 3);
    }

    public function markPaid(Booking $booking, User $owner): Booking
    {
        return DB::transaction(function () use ($booking, $owner): Booking {
            $court = Court::query()->lockForUpdate()->findOrFail($booking->court_id);
            $this->assertOwnerOwnsCourt($owner, $court);
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if ($locked->status !== 'confirmed') {
                throw ValidationException::withMessages([
                    'booking' => 'Seule une réservation confirmée peut être marquée comme payée.',
                ]);
            }

            if ($locked->match_mode !== 'solo' && $court->payment_mode !== 'on_site') {
                throw ValidationException::withMessages([
                    'booking' => 'Le paiement du créateur a déjà été traité en ligne.',
                ]);
            }

            if ($locked->paid_at === null) {
                $locked->update([
                    'payment_status' => 'paid',
                    'paid_at' => now(),
                    'payment_ref' => $locked->payment_ref ?: 'SIM-'.Str::upper(Str::random(12)),
                ]);
                $locked->loadMissing(['user', 'court']);
                if ($locked->user) {
                    $this->notifications->notify(
                        $locked->user,
                        'booking.paid',
                        'Paiement enregistré',
                        "Le paiement de votre réservation sur {$locked->court->name} a été enregistré par le club.",
                        ['booking_id' => $locked->id]
                    );
                }
            }
            if ($locked->match_mode !== 'solo') {
                $locked->refresh();
                $this->matches->recomputeBookingPayment($locked);
            }

            return $locked->refresh();
        }, attempts: 3);
    }

    public function markNoShow(Booking $booking, User $owner): Booking
    {
        return DB::transaction(function () use ($booking, $owner): Booking {
            $court = Court::query()->lockForUpdate()->findOrFail($booking->court_id);
            $this->assertOwnerOwnsCourt($owner, $court);
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $endsAt = $this->startsAt($locked)->setTimeFromTimeString($locked->end_time);

            if ($locked->status !== 'confirmed' || $endsAt->isFuture()) {
                throw ValidationException::withMessages([
                    'booking' => 'Un no-show ne peut être enregistré qu’après la fin d’une réservation confirmée.',
                ]);
            }

            if ($locked->no_show_at === null) {
                $locked->update(['no_show_at' => now()]);
                $locked->loadMissing(['user', 'court']);
                if ($locked->user) {
                    $this->notifications->notify(
                        $locked->user,
                        'booking.no_show',
                        'Absence enregistrée',
                        "Le club a enregistré votre absence pour la réservation sur {$locked->court->name}.",
                        ['booking_id' => $locked->id]
                    );
                }
            }

            return $locked->refresh();
        }, attempts: 3);
    }

    public function startsAt(Booking $booking): Carbon
    {
        return Carbon::parse($booking->date->toDateString().' '.$booking->start_time);
    }

    private function startsInFuture(Booking $booking): bool
    {
        return $this->startsAt($booking)->isFuture();
    }

    private function assertOwnerOwnsCourt(User $owner, Court $court): void
    {
        abort_unless($owner->isOwner() && $court->club()->where('owner_id', $owner->id)->exists(), 403);
    }

    private function soloPaymentAttributes(Booking $booking, ?User $user, float $amount): array
    {
        $attributes = ['price' => $amount];
        $hasSimulatedPayment = $booking->court->payment_mode !== 'on_site'
            && in_array($booking->payment_status, ['paid', 'partial'], true)
            && $booking->paid_at !== null
            && filled($booking->payment_ref);

        if (! $hasSimulatedPayment) {
            return $attributes;
        }

        $refundAmount = $booking->match_mode === 'solo'
            ? (float) $booking->price
            : (float) $booking->organizer_share;
        $this->payments->refund($booking->payment_ref, $refundAmount);
        $reference = $this->payments->charge(
            $user ?? User::query()->findOrFail($booking->user_id),
            $amount,
            'BOOKING-'.Str::upper(Str::random(16))
        );

        return array_merge($attributes, [
            'payment_ref' => $reference,
            'paid_at' => now(),
            'payment_status' => 'paid',
        ]);
    }
}
