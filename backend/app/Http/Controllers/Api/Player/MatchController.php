<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Http\Requests\MatchInvitationRequest;
use App\Http\Requests\MatchRequest;
use App\Models\Booking;
use App\Models\MatchInvitation;
use App\Services\MatchService;
use App\Support\BookingSummary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MatchController extends Controller
{
    /** Retourne les matchs consultables par le joueur selon les filtres et le périmètre choisis. */
    public function matches(Request $request): JsonResponse
    {
        abort_unless($request->user()->isPlayer(), 403, 'Les matchs ouverts sont réservés aux joueurs.');
        $filters = $request->validate([
            'sport' => ['nullable', 'integer', 'exists:sports,id'],
            'city' => ['nullable', 'integer', 'exists:cities,id'],
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'scope' => ['nullable', 'in:open,mine'],
            'level' => ['nullable', 'in:beginner,intermediate,advanced'],
        ]);
        $playerId = $request->user()->id;
        $scope = $filters['scope'] ?? 'open';
        $joinCutoff = now()->addHours((int) config('terrain.match_join_cutoff_hours', 2));

        $matches = Booking::query()
            ->with(['court.club.city', 'court.sport', 'user', 'players'])
            ->withCount('players')
            ->where('status', 'confirmed')
            ->whereDate('date', '>=', today())
            ->whereHas('court', fn (Builder $courts) => $courts
                ->where('is_active', true)
                ->whereHas('club', fn (Builder $clubs) => $clubs->where('status', 'published')))
            ->when($scope === 'open', fn (Builder $query) => $query
                ->where('match_mode', 'open')
                ->where('user_id', '!=', $playerId)
                ->whereRaw('bookings.players_needed > (select count(*) from match_players where match_players.booking_id = bookings.id)')
                ->where(function (Builder $deadline) use ($joinCutoff): void {
                    $deadline->whereDate('date', '>', $joinCutoff->toDateString())
                        ->orWhere(function (Builder $sameDay) use ($joinCutoff): void {
                            $sameDay->whereDate('date', $joinCutoff->toDateString())
                                ->where('start_time', '>', $joinCutoff->format('H:i:s'));
                        });
                }))
            ->when($scope === 'mine', fn (Builder $query) => $query
                ->whereIn('match_mode', ['open', 'closed'])
                ->where(
                    fn (Builder $mine) => $mine
                        ->where('user_id', $playerId)
                        ->orWhereHas('players', fn (Builder $players) => $players->whereKey($playerId))
                ))
            ->when(isset($filters['date']), fn (Builder $query) => $query->whereDate('date', $filters['date']))
            ->when(isset($filters['level']), fn (Builder $query) => $query->where('level', $filters['level']))
            ->whereHas('court', function (Builder $query) use ($filters): void {
                $query->when(isset($filters['sport']), fn (Builder $courts) => $courts->where('sport_id', $filters['sport']))
                    ->when(isset($filters['city']), fn (Builder $courts) => $courts->whereHas('club', fn (Builder $clubs) => $clubs->where('city_id', $filters['city'])));
            })
            ->orderBy('date')
            ->orderBy('start_time')
            ->paginate(12)
            ->through(fn (Booking $booking) => BookingSummary::make($booking));

        return response()->json($matches);
    }

    /** Retourne le détail d'un match fermé accessible avec son code d'invitation. */
    public function matchInvite(Request $request, string $code): JsonResponse
    {
        abort_unless($request->user()->isPlayer(), 403);
        $booking = Booking::query()
            ->with(['court.club.city', 'court.sport', 'user', 'players', 'review'])
            ->withCount('players')
            ->where('match_mode', 'closed')
            ->where('invite_code', $code)
            ->where('status', 'confirmed')
            ->where(function (Builder $future): void {
                $future->whereDate('date', '>', today())
                    ->orWhere(function (Builder $today): void {
                        $today->whereDate('date', today())
                            ->where('start_time', '>', now()->format('H:i:s'));
                    });
            })
            ->whereHas('court', fn (Builder $courts) => $courts
                ->where('is_active', true)
                ->whereHas('club', fn (Builder $clubs) => $clubs->where('status', 'published')))
            ->firstOrFail();

        return response()->json(['booking' => BookingSummary::make($booking, viaInvite: true)]);
    }

    /** Retourne les invitations reçues par le joueur et expire les invitations périmées. */
    public function playerInvitations(Request $request, MatchService $service): JsonResponse
    {
        $service->expirePendingInvitations();
        $user = $request->user();
        $email = mb_strtolower((string) $user->email);
        $invitations = MatchInvitation::query()
            ->with(['booking.court.club.city', 'booking.court.sport', 'booking.user', 'booking.players'])
            ->where(function (Builder $query) use ($user, $email): void {
                $query->where('invitee_id', $user->id)
                    ->orWhere(function (Builder $unmatched) use ($email): void {
                        $unmatched->whereNull('invitee_id')
                            ->whereRaw('LOWER(invitee_email) = ?', [$email]);
                    });
            })
            ->latest()
            ->paginate(10)
            ->through(fn (MatchInvitation $invitation) => [
                'id' => $invitation->id,
                'invitee_email' => $invitation->invitee_email,
                'message' => $invitation->message,
                'status' => $invitation->status,
                'created_at' => $invitation->created_at?->toISOString(),
                'invite_code' => $invitation->booking?->invite_code,
                'booking' => $invitation->booking
                    ? BookingSummary::make($invitation->booking, viaInvite: true)
                    : null,
            ]);

        return response()->json($invitations);
    }

    /** Utilise le même service que Blade et retourne les invitations créées au format JSON. */
    public function sendMatchInvitation(
        MatchInvitationRequest $request,
        Booking $booking,
        MatchService $service
    ): JsonResponse {
        $invitations = $service->inviteByEmail(
            $booking,
            $request->user(),
            $request->validated('emails'),
            $request->validated('message')
        );

        return response()->json([
            'invitations' => $invitations->map(fn (MatchInvitation $invitation) => [
                'id' => $invitation->id,
                'invitee_email' => $invitation->invitee_email,
                'status' => $invitation->status,
            ])->values(),
            'message' => config('mail.default') === 'log'
                ? 'Invitation(s) enregistrée(s). Les joueurs ayant un compte à cette adresse la voient dans « Invitations »; configurez SMTP pour envoyer un e-mail aux autres adresses.'
                : 'Invitation(s) enregistrée(s). Les joueurs déjà inscrits reçoivent une notification dans l’application; les autres reçoivent un e-mail.',
        ], 201);
    }

    /** Accepte une invitation et retourne la réservation rejointe. */
    public function acceptMatchInvitation(
        Request $request,
        MatchInvitation $invitation,
        MatchService $service
    ): JsonResponse {
        $booking = $service->acceptInvitation($invitation, $request->user());

        return response()->json([
            'booking' => BookingSummary::make(
                $booking->load(['court.club.city', 'court.sport', 'user', 'players', 'review'])->loadCount('players'),
                viaInvite: true
            ),
            'message' => 'Vous avez rejoint le match.',
        ]);
    }

    /** Refuse une invitation et retourne son nouvel état. */
    public function declineMatchInvitation(
        Request $request,
        MatchInvitation $invitation,
        MatchService $service
    ): JsonResponse {
        $declined = $service->declineInvitation($invitation, $request->user());

        return response()->json([
            'invitation' => [
                'id' => $declined->id,
                'status' => $declined->status,
            ],
            'message' => 'Invitation refusée.',
        ]);
    }

    /** Inscrit le joueur au match fermé correspondant au code d'invitation. */
    public function joinInviteMatch(Request $request, string $code, MatchService $service): JsonResponse
    {
        abort_unless($request->user()->isPlayer(), 403);
        $booking = Booking::query()
            ->where('match_mode', 'closed')
            ->where('invite_code', $code)
            ->where('status', 'confirmed')
            ->where(function (Builder $future): void {
                $future->whereDate('date', '>', today())
                    ->orWhere(function (Builder $today): void {
                        $today->whereDate('date', today())
                            ->where('start_time', '>', now()->format('H:i:s'));
                    });
            })
            ->firstOrFail();
        $service->join($booking, $request->user(), $code);

        return response()->json([
            'booking' => BookingSummary::make($booking->fresh()->load(['court.club.city', 'court.sport', 'user', 'players', 'review'])->loadCount('players'), viaInvite: true),
            'message' => 'Vous avez rejoint le match.',
        ]);
    }

    /** Met une réservation en mode solo ou ouvre/crée un match associé. */
    public function openMatch(MatchRequest $request, Booking $booking, MatchService $service): JsonResponse
    {
        $this->authorize('manageMatch', $booking);
        if ($request->validated('match_mode') === 'solo') {
            $solo = $service->makeSolo($booking, $request->user());

            return response()->json([
                'booking' => BookingSummary::make($solo->load(['court.club.city', 'court.sport', 'user', 'players', 'review'])->loadCount('players')),
                'message' => 'La réservation est repassée en mode solo.',
            ]);
        }

        $updated = $service->open(
            $booking,
            $request->user(),
            $request->validated('players_present'),
            $request->validated('players_needed'),
            $request->validated('level'),
            $request->validated('match_mode') ?? 'open',
            $request->validated('min_players') ? (int) $request->validated('min_players') : null
        );

        return response()->json([
            'booking' => BookingSummary::make($updated->load(['court.club.city', 'court.sport', 'user', 'players', 'review'])->loadCount('players')),
            'message' => $updated->match_mode === 'open'
                ? 'Match ouvert aux inscriptions.'
                : 'Match fermé créé avec un code d’invitation.',
        ]);
    }

    /** Ferme les inscriptions au match associé à la réservation. */
    public function closeMatch(Request $request, Booking $booking, MatchService $service): JsonResponse
    {
        $this->authorize('manageMatch', $booking);
        $closed = $service->close($booking, $request->user());

        return response()->json([
            'booking' => BookingSummary::make($closed->load(['court.club.city', 'court.sport', 'user', 'players', 'review'])->loadCount('players')),
            'message' => 'Match fermé.',
        ]);
    }

    /** Rouvre les inscriptions au match associé à la réservation. */
    public function reopenMatch(Request $request, Booking $booking, MatchService $service): JsonResponse
    {
        $this->authorize('manageMatch', $booking);
        $updated = $service->reopen($booking, $request->user());

        return response()->json(['booking' => BookingSummary::make($updated), 'message' => 'Match rouvert aux inscriptions.']);
    }

    /** Retire le mode match et conserve la réservation en mode solo. */
    public function makeMatchSolo(Request $request, Booking $booking, MatchService $service): JsonResponse
    {
        $this->authorize('manageMatch', $booking);
        $updated = $service->makeSolo($booking, $request->user());

        return response()->json(['booking' => BookingSummary::make($updated), 'message' => 'La réservation est repassée en mode solo.']);
    }

    /** Renouvelle le code nécessaire pour inviter des joueurs au match fermé. */
    public function regenerateMatchInviteCode(Request $request, Booking $booking, MatchService $service): JsonResponse
    {
        $this->authorize('manageMatch', $booking);
        $code = $service->regenerateInviteCode($booking, $request->user());

        return response()->json(['invite_code' => $code, 'message' => 'Le code d’invitation a été renouvelé.']);
    }

    /** Inscrit le joueur à un match ouvert. */
    public function joinMatch(Request $request, Booking $booking, MatchService $service): JsonResponse
    {
        abort_unless($request->user()->isPlayer(), 403);
        abort_unless($booking->match_mode === 'open', 404);
        $service->join($booking, $request->user());

        return response()->json([
            'booking' => BookingSummary::make($booking->fresh()->load(['court.club.city', 'court.sport', 'user', 'players', 'review'])->loadCount('players')),
            'message' => 'Vous avez rejoint le match.',
        ]);
    }

    /** Retire le joueur du match auquel il participe. */
    public function leaveMatch(Request $request, Booking $booking, MatchService $service): JsonResponse
    {
        abort_unless($request->user()->isPlayer(), 403);
        $service->leave($booking, $request->user());

        return response()->json([
            'booking' => BookingSummary::make($booking->fresh()->load(['court.club.city', 'court.sport', 'user', 'players', 'review'])->loadCount('players')),
            'message' => 'Vous avez quitté le match.',
        ]);
    }
}
