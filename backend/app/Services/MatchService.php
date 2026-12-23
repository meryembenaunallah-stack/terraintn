<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Court;
use App\Models\MatchInvitation;
use App\Models\User;
use App\Mail\MatchInvitationMail;
use App\Services\Payments\PaymentGateway;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Collection;

class MatchService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly PaymentGateway $payments
    ) {}

    public function prepareConfiguration(
        Court $court,
        int $playersPresent,
        int $playersNeeded,
        ?string $level,
        string $mode = 'open',
        ?int $minPlayers = null,
        ?float $bookingPrice = null
    ): array {
        $court->loadMissing(['sport', 'club']);
        $total = $playersPresent + $playersNeeded;

        if (! in_array($mode, ['open', 'closed'], true)) {
            throw ValidationException::withMessages(['match_mode' => 'Le mode du match doit être ouvert ou fermé.']);
        }
        if ($mode === 'open' && ! $court->club->allow_open_matches) {
            throw ValidationException::withMessages(['match_mode' => 'Ce club n’autorise pas les matchs ouverts.']);
        }
        if (
            $playersPresent < 1
            || $playersNeeded < 1
            || ! in_array($level, ['beginner', 'intermediate', 'advanced'], true)
        ) {
            throw ValidationException::withMessages([
                'players_needed' => 'La composition de cette équipe ne respecte pas la capacité du sport.',
            ]);
        }
        if ($total < (int) $court->sport->min_players || $total > (int) $court->sport->max_players) {
            throw ValidationException::withMessages([
                'players_needed' => 'Le nombre total de joueurs doit être compris entre '
                    .$court->sport->min_players.' et '.$court->sport->max_players.' pour ce sport.',
            ]);
        }
        $sportName = mb_strtolower(trim((string) $court->sport->name));
        if (str_contains($sportName, 'padel') && $total !== 4) {
            throw ValidationException::withMessages([
                'players_needed' => 'Une partie de padel doit compter exactement 4 joueurs au total.',
            ]);
        }
        if (str_contains($sportName, 'tennis') && ! in_array($total, [2, 4], true)) {
            throw ValidationException::withMessages([
                'players_needed' => 'Une partie de tennis doit compter 2 ou 4 joueurs au total.',
            ]);
        }

        $ratio = (float) config('terrain.match_min_ratio', 0.8);
        $minimum = $minPlayers ?? (int) ceil($total * $ratio);
        if ($minimum < 2 || $minimum > $total) {
            throw ValidationException::withMessages([
                'min_players' => 'Le minimum de joueurs doit être compris entre 2 et la capacité du match.',
            ]);
        }

        $rounding = (float) config('terrain.share_rounding', 0.1);
        $price = $bookingPrice ?? ((float) $court->price_per_hour * ($court->slot_duration / 60));
        $share = round(ceil(($price / $total) / $rounding) * $rounding, 3);
        $organizerShare = round($price - ($share * $playersNeeded), 3);
        if ($organizerShare <= 0) {
            throw ValidationException::withMessages([
                'players_needed' => 'La part du créateur doit rester supérieure à zéro.',
            ]);
        }

        return [
            'match_mode' => $mode,
            'is_open' => $mode === 'open',
            'players_present' => $playersPresent,
            'players_needed' => $playersNeeded,
            'level' => $level,
            'share_per_player' => $share,
            'organizer_share' => $organizerShare,
            'min_players' => $minimum,
            'invite_code' => $mode === 'closed' ? $this->newInviteCode() : null,
        ];
    }

    public function open(
        Booking $booking,
        User $user,
        int $playersPresent,
        int $playersNeeded,
        string $level,
        string $mode = 'open',
        ?int $minPlayers = null
    ): Booking {
        return DB::transaction(function () use ($booking, $user, $playersPresent, $playersNeeded, $level, $mode, $minPlayers): Booking {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if ($locked->user_id !== $user->id || $locked->status !== 'confirmed' || ! $this->startsInFuture($locked)) {
                throw ValidationException::withMessages([
                    'booking' => 'Seule une réservation confirmée à venir peut ouvrir un match.',
                ]);
            }

            $court = $locked->court()->with('sport', 'club')->firstOrFail();
            $configuration = $this->prepareConfiguration(
                $court,
                $playersPresent,
                $playersNeeded,
                $level,
                $mode,
                $minPlayers,
                (float) $locked->price
            );
            if ($playersNeeded < $locked->players()->count()) {
                throw ValidationException::withMessages([
                    'players_needed' => 'Le nombre de places recherchées ne peut pas être inférieur aux joueurs déjà inscrits.',
                ]);
            }

            $paymentAttributes = [];
            if (
                $locked->match_mode === 'solo'
                && $court->payment_mode !== 'on_site'
                && $locked->paid_at
                && $locked->payment_ref
            ) {
                $this->payments->refund(
                    $locked->payment_ref,
                    round((float) $locked->price - (float) $configuration['organizer_share'], 3)
                );
                $paymentAttributes = [
                    'payment_status' => 'partial',
                ];
            }

            $locked->update(array_merge($configuration, $paymentAttributes));
            $locked->loadMissing(['court.club.owner', 'user']);
            $this->notifications->notify(
                $locked->court->club->owner,
                'match.opened',
                $mode === 'open' ? 'Nouveau match ouvert' : 'Match fermé créé',
                "{$locked->user?->name} a créé un match sur {$locked->court->name}.",
                ['booking_id' => $locked->id]
            );

            return $locked->refresh();
        }, attempts: 3);
    }

    public function close(Booking $booking, User $user): Booking
    {
        return DB::transaction(function () use ($booking, $user): Booking {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $this->assertOrganizer($locked, $user);
            if ($locked->match_mode !== 'open') {
                throw ValidationException::withMessages(['match' => 'Seul un match ouvert peut être fermé.']);
            }

            $locked->update([
                'match_mode' => 'closed',
                'is_open' => false,
                'invite_code' => $this->newInviteCode(),
            ]);
            $this->notifyClub($locked, 'match.closed', 'Match fermé', "{$user->name} a fermé les inscriptions au match.");

            return $locked->refresh();
        }, attempts: 3);
    }

    public function reopen(Booking $booking, User $user): Booking
    {
        return DB::transaction(function () use ($booking, $user): Booking {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $this->assertOrganizer($locked, $user);
            if ($locked->match_mode !== 'closed' || $locked->status !== 'confirmed') {
                throw ValidationException::withMessages(['match' => 'Seul un match fermé et confirmé peut être rouvert.']);
            }

            $locked->loadMissing('court.club');
            if (! $locked->court->club->allow_open_matches) {
                throw ValidationException::withMessages(['match' => 'Ce club n’autorise pas les matchs ouverts.']);
            }
            $locked->update(['match_mode' => 'open', 'is_open' => true, 'invite_code' => null]);
            $this->notifyClub($locked, 'match.opened', 'Match rouvert', "{$user->name} a rouvert le match.");

            return $locked->refresh();
        }, attempts: 3);
    }

    public function makeSolo(Booking $booking, User $user): Booking
    {
        return DB::transaction(function () use ($booking, $user): Booking {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $this->assertOrganizer($locked, $user);
            if ($locked->players()->exists()) {
                throw ValidationException::withMessages(['match' => 'Un match avec des joueurs inscrits ne peut pas redevenir une réservation solo.']);
            }

            $wasMatch = $locked->match_mode !== 'solo';
            $locked->loadMissing(['court', 'user']);
            $paymentAttributes = [];
            if (
                $locked->match_mode !== 'solo'
                && $locked->payment_status !== 'paid'
                && $locked->court->payment_mode !== 'on_site'
                && $locked->paid_at
                && $locked->payment_ref
            ) {
                $this->payments->refund($locked->payment_ref, (float) $locked->organizer_share);
                $paymentAttributes = [
                    'payment_ref' => $this->payments->charge(
                        $locked->user,
                        (float) $locked->price,
                        'BOOKING-'.Str::upper(Str::random(16))
                    ),
                    'paid_at' => now(),
                    'payment_status' => 'paid',
                ];
            }

            $locked->update(array_merge([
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
            if ($wasMatch) {
                $this->notifyClub($locked, 'match.closed', 'Match terminé', "{$user->name} a repassé sa réservation en mode solo.");
            }

            return $locked->refresh();
        }, attempts: 3);
    }

    public function regenerateInviteCode(Booking $booking, User $user): string
    {
        return DB::transaction(function () use ($booking, $user): string {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $this->assertOrganizer($locked, $user);
            if ($locked->match_mode !== 'closed') {
                throw ValidationException::withMessages(['match' => 'Un code ne peut être généré que pour un match fermé.']);
            }

            $locked->update(['invite_code' => $this->newInviteCode()]);

            return $locked->invite_code;
        }, attempts: 3);
    }

    public function inviteByEmail(Booking $booking, User $organizer, array $emails, ?string $message = null): Collection
    {
        // Normaliser les adresses évite de créer deux invitations pour la même adresse avec des majuscules ou espaces différents.
        $emails = array_values(array_unique(array_map(
            fn (string $email): string => mb_strtolower(trim($email)),
            $emails
        )));
        $this->expirePendingInvitations($booking->id);

        $invitations = DB::transaction(function () use ($booking, $organizer, $emails, $message): Collection {
            // Le verrou empêche deux demandes simultanées de dépasser le nombre de places disponibles.
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $this->assertOrganizer($locked, $organizer);

            if (
                $locked->status !== 'confirmed'
                || ! in_array($locked->match_mode, ['open', 'closed'], true)
                || ($locked->match_mode === 'closed' && blank($locked->invite_code))
                || ! $this->startsInFuture($locked)
            ) {
                throw ValidationException::withMessages([
                    'match' => 'Seul un match ouvert ou fermé et confirmé à venir peut être envoyé par e-mail.',
                ]);
            }

            $locked->loadMissing(['court.club.owner', 'user']);
            $players = $locked->players()->count();
            $pending = MatchInvitation::query()
                ->where('booking_id', $locked->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->get()
                ->keyBy(fn (MatchInvitation $invitation): string => mb_strtolower($invitation->invitee_email));
            $available = (int) $locked->players_needed - $players - $pending->count();
            $created = collect();

            foreach ($emails as $email) {
                $existing = $pending->get($email);
                $storedInvitation = MatchInvitation::query()
                    ->where('booking_id', $locked->id)
                    ->where('invitee_email', $email)
                    ->lockForUpdate()
                    ->first();
                $invitee = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
                if (
                    ($invitee && ! $invitee->isPlayer())
                    || ($invitee && (int) $invitee->id === (int) $locked->user_id)
                    || ($invitee && $locked->players()->whereKey($invitee->id)->exists())
                ) {
                    throw ValidationException::withMessages([
                        'emails' => "L’adresse {$email} ne peut pas être invitée à ce match.",
                    ]);
                }
                if ($storedInvitation?->status === 'accepted') {
                    throw ValidationException::withMessages([
                        'emails' => "L’invitation envoyée à {$email} a déjà été acceptée.",
                    ]);
                }

                if (! $existing && $available <= 0) {
                    throw ValidationException::withMessages([
                        'emails' => 'Il n’y a pas assez de places libres pour toutes ces invitations.',
                    ]);
                }

                $invitation = MatchInvitation::query()->updateOrCreate(
                    ['booking_id' => $locked->id, 'invitee_email' => $email],
                    [
                        'inviter_id' => $organizer->id,
                        'invitee_id' => $invitee?->id,
                        'message' => $message,
                        'status' => 'pending',
                    ]
                );
                $created->push($invitation);
                if (! $existing) {
                    $available--;
                }
                if ($invitee) {
                    // Un compte existant reçoit une notification interne; l’e-mail est réservé aux adresses sans compte.
                    $this->notifications->notify(
                        $invitee,
                        'match.invited',
                        'Invitation à un match',
                        "{$organizer->name} vous invite à rejoindre un match sur {$locked->court->name}.",
                        ['booking_id' => $locked->id]
                    );
                }
            }

            return $created;
        }, attempts: 3);

        $mailBooking = Booking::query()
            ->with(['court.club.city', 'court.sport', 'user'])
            ->findOrFail($booking->id);
        $frontendUrl = rtrim((string) config('terrain.frontend_url'), '/');
        $inviteUrl = $mailBooking->match_mode === 'closed'
            ? $frontendUrl.'/player/match/invite/'.rawurlencode((string) $mailBooking->invite_code)
            : $frontendUrl.'/player/invitations';
        foreach ($invitations as $invitation) {
            // Les joueurs déjà inscrits répondent depuis leur espace; seuls les invités sans compte reçoivent le courriel.
            if ($invitation->invitee_id !== null) {
                continue;
            }

            Mail::to($invitation->invitee_email)->send(
                new MatchInvitationMail($mailBooking, $inviteUrl, $invitation->message)
            );
        }

        return $invitations->map(fn (MatchInvitation $invitation): MatchInvitation => $invitation->refresh());
    }

    public function attachPendingInvitationsForUser(User $user): int
    {
        $this->expirePendingInvitations();
        $invitations = MatchInvitation::query()
            ->where('status', 'pending')
            ->whereNull('invitee_id')
            ->whereRaw('LOWER(invitee_email) = ?', [mb_strtolower($user->email)])
            ->get(['id', 'booking_id']);
        $attached = 0;

        foreach ($invitations as $candidate) {
            $didAttach = DB::transaction(function () use ($candidate, $user): bool {
                $booking = Booking::query()->lockForUpdate()->find($candidate->booking_id);
                $invitation = MatchInvitation::query()->lockForUpdate()->find($candidate->id);
                if (! $invitation || $invitation->status !== 'pending' || $invitation->invitee_id !== null) {
                    return false;
                }
                if (! $booking || ! $this->invitationIsJoinable($booking)) {
                    $invitation->update(['status' => 'expired']);

                    return false;
                }

                $invitation->update(['invitee_id' => $user->id]);
                $this->notifications->notify(
                    $user,
                    'match.invited',
                    'Invitation à un match',
                    'Vous avez reçu une invitation à rejoindre un match.',
                    ['booking_id' => $booking->id]
                );

                return true;
            }, attempts: 3);
            $attached += $didAttach ? 1 : 0;
        }

        return $attached;
    }

    public function acceptInvitation(MatchInvitation $invitation, User $user): Booking
    {
        $this->expirePendingInvitations($invitation->booking_id);
        $bookingId = (int) $invitation->booking_id;

        return DB::transaction(function () use ($invitation, $user, $bookingId): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);
            $lockedInvitation = MatchInvitation::query()->lockForUpdate()->findOrFail($invitation->id);
            abort_unless($user->isPlayer(), 403);
            $recipientMatches = $lockedInvitation->invitee_id !== null
                ? (int) $lockedInvitation->invitee_id === (int) $user->id
                : mb_strtolower($lockedInvitation->invitee_email) === mb_strtolower($user->email);
            abort_unless($recipientMatches, 403);

            if (
                (int) $lockedInvitation->booking_id !== $bookingId
                || $lockedInvitation->status !== 'pending'
                || ! $this->invitationIsJoinable($booking)
            ) {
                throw ValidationException::withMessages(['invitation' => 'Cette invitation a expiré ou ne peut plus être acceptée.']);
            }

            $this->joinLocked($booking, $user, $booking->invite_code, $lockedInvitation);
            $lockedInvitation->update([
                'invitee_id' => $user->id,
                'status' => 'accepted',
            ]);

            return $booking->refresh();
        }, attempts: 3);
    }

    public function declineInvitation(MatchInvitation $invitation, User $user): MatchInvitation
    {
        $this->expirePendingInvitations($invitation->booking_id);
        $bookingId = (int) $invitation->booking_id;

        return DB::transaction(function () use ($invitation, $user, $bookingId): MatchInvitation {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);
            $lockedInvitation = MatchInvitation::query()->lockForUpdate()->findOrFail($invitation->id);
            abort_unless($user->isPlayer(), 403);
            $recipientMatches = $lockedInvitation->invitee_id !== null
                ? (int) $lockedInvitation->invitee_id === (int) $user->id
                : mb_strtolower($lockedInvitation->invitee_email) === mb_strtolower($user->email);
            abort_unless($recipientMatches, 403);

            if (
                (int) $lockedInvitation->booking_id !== $bookingId
                || $lockedInvitation->status !== 'pending'
                || ! $this->invitationIsJoinable($booking)
            ) {
                throw ValidationException::withMessages(['invitation' => 'Cette invitation a expiré ou ne peut plus être refusée.']);
            }

            $lockedInvitation->update(['invitee_id' => $user->id, 'status' => 'declined']);
            $this->notifications->notify(
                $lockedInvitation->inviter,
                'match.invitation_declined',
                'Invitation refusée',
                "{$user->name} a décliné votre invitation à un match.",
                ['booking_id' => $booking->id]
            );

            return $lockedInvitation->refresh();
        }, attempts: 3);
    }

    public function cancelInvitation(MatchInvitation $invitation, User $organizer): MatchInvitation
    {
        $this->expirePendingInvitations($invitation->booking_id);

        return DB::transaction(function () use ($invitation, $organizer): MatchInvitation {
            $booking = Booking::query()->lockForUpdate()->findOrFail($invitation->booking_id);
            $lockedInvitation = MatchInvitation::query()->lockForUpdate()->findOrFail($invitation->id);
            $this->assertOrganizer($booking, $organizer);

            if ($lockedInvitation->status !== 'pending') {
                throw ValidationException::withMessages([
                    'invitation' => 'Seule une invitation en attente peut être annulée.',
                ]);
            }

            $lockedInvitation->update(['status' => 'cancelled']);

            return $lockedInvitation->refresh();
        }, attempts: 3);
    }

    public function expirePendingInvitations(?int $bookingId = null): int
    {
        $query = MatchInvitation::query()->where('status', 'pending');
        if ($bookingId !== null) {
            $query->where('booking_id', $bookingId);
        }
        $invitations = $query->get(['id', 'booking_id']);
        $expired = 0;

        foreach ($invitations as $candidate) {
            $didExpire = DB::transaction(function () use ($candidate): bool {
                $booking = Booking::query()->lockForUpdate()->find($candidate->booking_id);
                $invitation = MatchInvitation::query()->lockForUpdate()->find($candidate->id);
                if (! $invitation || $invitation->status !== 'pending') {
                    return false;
                }
                if ($invitation->created_at && $invitation->created_at->lte(now()->subHours(24))) {
                    $invitation->update(['status' => 'expired']);

                    return true;
                }
                if ($booking && $this->invitationIsJoinable($booking)) {
                    return false;
                }

                $invitation->update(['status' => 'expired']);

                return true;
            }, attempts: 3);
            $expired += $didExpire ? 1 : 0;
        }

        return $expired;
    }

    public function join(Booking $booking, User $user, ?string $inviteCode = null): void
    {
        $this->expirePendingInvitations($booking->id);
        DB::transaction(function () use ($booking, $user, $inviteCode): void {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $invitation = MatchInvitation::query()
                ->where('booking_id', $locked->id)
                ->where('status', 'pending')
                ->whereRaw('LOWER(invitee_email) = ?', [mb_strtolower($user->email)])
                ->lockForUpdate()
                ->first();
            $this->joinLocked($locked, $user, $inviteCode, $invitation);
        }, attempts: 3);
    }

    public function leave(Booking $booking, User $user): void
    {
        DB::transaction(function () use ($booking, $user): void {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            if (
                $locked->status !== 'confirmed'
                || $locked->match_mode === 'solo'
                || ! $this->startsInFuture($locked)
                || ! $locked->players()->whereKey($user->id)->exists()
            ) {
                throw ValidationException::withMessages(['match' => 'Vous ne pouvez plus quitter ce match.']);
            }

            $locked->loadMissing(['user', 'court.club.owner']);
            $pivot = DB::table('match_players')
                ->where('booking_id', $locked->id)
                ->where('user_id', $user->id)
                ->first();
            $club = $locked->court->club;
            $refundBefore = $this->startsAt($locked)->subHours((int) $club->cancellation_hours);
            $refund = $pivot->payment_status === 'paid' && now()->lt($refundBefore) && $pivot->payment_ref;
            if ($refund) {
                $this->payments->refund($pivot->payment_ref, (float) $pivot->amount);
                DB::table('match_players')
                    ->where('booking_id', $locked->id)
                    ->where('user_id', $user->id)
                    ->update(['payment_status' => 'refunded', 'refunded_at' => now()]);
            }

            $locked->players()->detach($user->id);
            $this->recomputeBookingPaymentLocked($locked);
            $this->notifications->notify(
                $locked->user,
                'match.left',
                'Un joueur a quitté votre match',
                "{$user->name} a quitté votre match sur {$locked->court->name}.",
                ['booking_id' => $locked->id]
            );
            $this->notifications->notify(
                $club->owner,
                'match.left',
                'Un joueur a quitté un match',
                "{$user->name} a quitté un match sur {$locked->court->name}.",
                ['booking_id' => $locked->id]
            );
        }, attempts: 3);
    }

    public function recomputeBookingPayment(Booking $booking): Booking
    {
        return DB::transaction(function () use ($booking): Booking {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $this->recomputeBookingPaymentLocked($locked);

            return $locked->refresh();
        }, attempts: 3);
    }

    public function markPlayerPaid(Booking $booking, User $owner, User $player): Booking
    {
        return DB::transaction(function () use ($booking, $owner, $player): Booking {
            $locked = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $locked->loadMissing('court.club');
            abort_unless($owner->isOwner() && $locked->court->club->owner_id === $owner->id, 403);
            if ($locked->court->payment_mode !== 'on_site') {
                throw ValidationException::withMessages(['payment' => 'Le paiement d’un joueur ne peut être confirmé que sur place.']);
            }
            if (! $locked->players()->whereKey($player->id)->exists()) {
                throw ValidationException::withMessages(['player' => 'Ce joueur n’est pas inscrit à ce match.']);
            }

            $locked->players()->updateExistingPivot($player->id, [
                'payment_status' => 'paid',
                'payment_ref' => 'SIM-'.Str::upper(Str::random(12)),
                'paid_at' => now(),
            ]);
            $this->recomputeBookingPaymentLocked($locked);
            $this->notifications->notify(
                $player,
                'match.player_paid',
                'Paiement enregistré',
                'Le club a confirmé votre paiement pour le match.',
                ['booking_id' => $locked->id]
            );

            return $locked->refresh();
        }, attempts: 3);
    }

    public function expireUnderfilledMatches(): int
    {
        $this->expirePendingInvitations();
        $deadline = now()->addHours((int) config('terrain.match_confirm_deadline_hours', 3));
        $candidates = Booking::query()
            ->where('status', 'confirmed')
            ->whereIn('match_mode', ['open', 'closed'])
            ->whereNull('cancelled_at')
            ->whereDate('date', '>=', today()->toDateString())
            ->whereDate('date', '<=', $deadline->toDateString())
            ->get();
        $expired = 0;

        foreach ($candidates as $candidate) {
            $didExpire = DB::transaction(function () use ($candidate, $deadline): bool {
                $booking = Booking::query()->lockForUpdate()->find($candidate->id);
                if (! $booking || $booking->status !== 'confirmed' || ! in_array($booking->match_mode, ['open', 'closed'], true)) {
                    return false;
                }
                $start = $this->startsAt($booking);
                if (! $start->gt(now()) || ! $start->lte($deadline)) {
                    return false;
                }

                $booking->loadMissing(['court.club.owner', 'user', 'players']);
                $players = $booking->players;
                if ((int) $booking->players_present + $players->count() >= (int) $booking->min_players) {
                    return false;
                }

                $playersRefunded = false;
                foreach ($players as $player) {
                    if ($player->pivot->payment_status === 'paid' && $player->pivot->payment_ref) {
                        $this->payments->refund($player->pivot->payment_ref, (float) $player->pivot->amount);
                        $booking->players()->updateExistingPivot($player->id, [
                            'payment_status' => 'refunded',
                            'refunded_at' => now(),
                        ]);
                        $playersRefunded = true;
                    }
                    $this->notifications->notify(
                        $player,
                        'match.expired',
                        'Match annulé : joueurs insuffisants',
                        'Le match a été annulé car le nombre minimum de joueurs n’a pas été atteint.',
                        ['booking_id' => $booking->id]
                    );
                }

                $organizerWasPaid = $booking->paid_at !== null && $booking->court->payment_mode !== 'on_site';
                if ($organizerWasPaid && $booking->payment_ref) {
                    $this->payments->refund($booking->payment_ref, (float) $booking->organizer_share);
                }
                $this->notifications->notify(
                    $booking->user,
                    'match.expired',
                    'Match annulé : joueurs insuffisants',
                    $organizerWasPaid
                        ? 'Votre part a été remboursée car le nombre minimum de joueurs n’a pas été atteint.'
                        : 'Le match a été annulé car le nombre minimum de joueurs n’a pas été atteint.',
                    ['booking_id' => $booking->id]
                );

                $booking->update([
                    'status' => 'cancelled',
                    'cancelled_by' => 'system',
                    'cancel_reason' => 'Nombre minimum de joueurs non atteint',
                    'cancelled_at' => now(),
                    'refunded_at' => ($organizerWasPaid || $playersRefunded) ? now() : null,
                    'payment_status' => 'unpaid',
                    'match_mode' => 'closed',
                    'is_open' => false,
                ]);
                $booking->loadMissing('court.club.owner');
                $this->notifications->notify(
                    $booking->court->club->owner,
                    'match.expired',
                    'Match annulé automatiquement',
                    'Un match a été annulé car le nombre minimum de joueurs n’a pas été atteint.',
                    ['booking_id' => $booking->id]
                );

                return true;
            }, attempts: 3);
            $expired += $didExpire ? 1 : 0;
        }

        return $expired;
    }

    public function sendUnderfilledMatchReminders(): int
    {
        $reminderStart = now()->addHours(5)->addMinutes(50);
        $reminderEnd = now()->addHours(6);
        $candidates = Booking::query()
            ->where('status', 'confirmed')
            ->whereIn('match_mode', ['open', 'closed'])
            ->whereNull('reminded_at')
            ->whereDate('date', '>=', today()->toDateString())
            ->whereDate('date', '<=', $reminderEnd->toDateString())
            ->get();
        $sent = 0;

        foreach ($candidates as $candidate) {
            $didSend = DB::transaction(function () use ($candidate, $reminderStart, $reminderEnd): bool {
                $booking = Booking::query()->lockForUpdate()->find($candidate->id);
                if (! $booking || $booking->reminded_at || ! in_array($booking->match_mode, ['open', 'closed'], true)) {
                    return false;
                }
                $start = $this->startsAt($booking);
                if (! $start->gt($reminderStart) || ! $start->lte($reminderEnd)) {
                    return false;
                }
                $missing = (int) $booking->min_players - ((int) $booking->players_present + $booking->players()->count());
                if ($missing <= 0) {
                    return false;
                }

                $booking->loadMissing(['user', 'court']);
                $booking->update(['reminded_at' => now()]);
                $this->notifications->notify(
                    $booking->user,
                    'match.reminder',
                    'Rappel : votre match approche',
                    "Il manque {$missing} joueur".($missing > 1 ? 's' : '').' pour atteindre le minimum requis.',
                    ['booking_id' => $booking->id]
                );

                return true;
            }, attempts: 3);
            $sent += $didSend ? 1 : 0;
        }

        return $sent;
    }

    public function sharePerPlayer(Booking $booking): float
    {
        if ($booking->share_per_player !== null) {
            return (float) $booking->share_per_player;
        }

        $playersPresent = max(1, (int) $booking->players_present);

        return round((float) $booking->price / ($playersPresent + $booking->players()->count()), 3);
    }

    private function recomputeBookingPaymentLocked(Booking $booking): void
    {
        $booking->loadMissing('court');
        $players = $booking->players()->get();
        $allPlayersPaid = $players->every(fn (User $player) => $player->pivot->payment_status === 'paid');
        $organizerPaid = $booking->paid_at !== null && $booking->refunded_at === null;
        $complete = $booking->players_needed !== null && $players->count() >= (int) $booking->players_needed;

        $booking->update([
            'payment_status' => $complete && $organizerPaid && $allPlayersPaid
                ? 'paid'
                : ($booking->court->payment_mode === 'on_site' ? 'unpaid' : 'partial'),
        ]);
    }

    private function joinLocked(
        Booking $booking,
        User $user,
        ?string $inviteCode = null,
        ?MatchInvitation $invitation = null
    ): void {
        $booking->loadMissing(['court.club.owner', 'user']);
        $start = $this->startsAt($booking);
        $registered = $booking->players()->count();
        $pendingInvitations = MatchInvitation::query()
            ->where('booking_id', $booking->id)
            ->where('status', 'pending')
            ->when($invitation, fn ($query) => $query->where('id', '!=', $invitation->id))
            ->count();

        if (
            $booking->status !== 'confirmed'
            || $booking->match_mode === 'solo'
            || ! $start->gt(now()->addHours((int) config('terrain.match_join_cutoff_hours', 2)))
            || (int) $booking->user_id === (int) $user->id
            || $booking->players()->whereKey($user->id)->exists()
            || $registered + $pendingInvitations >= (int) $booking->players_needed
            || (
                $booking->match_mode === 'closed'
                && $invitation === null
            )
        ) {
            throw ValidationException::withMessages([
                'match' => 'Ce match est fermé, complet ou votre inscription n’est pas possible.',
            ]);
        }

        $overlap = Booking::query()
            ->where('id', '!=', $booking->id)
            ->where('status', 'confirmed')
            ->whereDate('date', $booking->date->toDateString())
            ->where('start_time', '<', $booking->end_time)
            ->where('end_time', '>', $booking->start_time)
            ->where(function ($query) use ($user): void {
                $query->where('user_id', $user->id)
                    ->orWhereHas('players', fn ($players) => $players->whereKey($user->id));
            })
            ->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['match' => 'Vous avez déjà une réservation ou un match à cette heure.']);
        }

        $amount = (float) $booking->share_per_player;
        $online = $booking->court->payment_mode !== 'on_site';
        $paymentRef = $online
            ? $this->payments->charge($user, $amount, 'MATCH-'.$booking->id.'-'.$user->id.'-'.Str::upper(Str::random(6)))
            : null;
        $booking->players()->attach($user->id, [
            'amount' => $amount,
            'payment_status' => $online ? 'paid' : 'pending',
            'payment_ref' => $paymentRef,
            'paid_at' => $online ? now() : null,
        ]);
        $this->recomputeBookingPaymentLocked($booking);

        if ($invitation) {
            $invitation->update(['invitee_id' => $user->id, 'status' => 'accepted']);
        }
        $this->notifications->notify(
            $booking->user,
            'match.joined',
            'Nouveau joueur inscrit',
            "{$user->name} a rejoint votre match sur {$booking->court->name}.",
            ['booking_id' => $booking->id, 'player_id' => $user->id]
        );
        $this->notifications->notify(
            $booking->court->club->owner,
            'match.joined',
            'Inscription à un match',
            "{$user->name} a rejoint un match sur {$booking->court->name}.",
            ['booking_id' => $booking->id, 'player_id' => $user->id]
        );
    }

    private function invitationIsJoinable(Booking $booking): bool
    {
        return $booking->status === 'confirmed'
            && in_array($booking->match_mode, ['open', 'closed'], true)
            && ($booking->match_mode !== 'closed' || filled($booking->invite_code))
            && $this->startsAt($booking)->gt(now()->addHours((int) config('terrain.match_join_cutoff_hours', 2)));
    }

    private function notifyClub(Booking $booking, string $type, string $title, string $body): void
    {
        $booking->loadMissing('court.club.owner');
        $this->notifications->notify($booking->court->club->owner, $type, $title, $body, ['booking_id' => $booking->id]);
    }

    private function assertOrganizer(Booking $booking, User $user): void
    {
        abort_unless((int) $booking->user_id === (int) $user->id, 403);
    }

    private function startsAt(Booking $booking): Carbon
    {
        return Carbon::parse($booking->date->toDateString().' '.$booking->start_time);
    }

    private function startsInFuture(Booking $booking): bool
    {
        return $this->startsAt($booking)->isFuture();
    }

    private function newInviteCode(): string
    {
        do {
            $code = Str::upper(Str::random(10));
        } while (Booking::query()->where('invite_code', $code)->exists());

        return $code;
    }
}
