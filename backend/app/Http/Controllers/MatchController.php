<?php

namespace App\Http\Controllers;

use App\Http\Requests\MatchRequest;
use App\Http\Requests\MatchInvitationRequest;
use App\Models\Booking;
use App\Models\MatchInvitation;
use App\Models\City;
use App\Models\Sport;
use App\Services\MatchService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MatchController extends Controller
{
    /** Affiche les invitations reçues ou envoyées correspondant au joueur connecté. */
    public function invitations(Request $request): View
    {
        abort_unless($request->user()->isPlayer(), 403);
        app(MatchService::class)->expirePendingInvitations();
        $email = mb_strtolower((string) $request->user()->email);
        $invitations = MatchInvitation::query()
            ->with(['booking.court.club.city', 'booking.court.sport', 'booking.user', 'booking.players'])
            ->where(function (Builder $query) use ($request, $email): void {
                $query->where('invitee_id', $request->user()->id)
                    ->orWhere(function (Builder $unmatched) use ($email): void {
                        $unmatched->whereNull('invitee_id')
                            ->whereRaw('LOWER(invitee_email) = ?', [$email]);
                    });
            })
            ->latest()
            ->paginate(10);

        return view('matches.invitations', compact('invitations'));
    }

    /** Délègue l'envoi au service puis affiche un message adapté à la configuration e-mail. */
    public function invite(MatchInvitationRequest $request, Booking $booking, MatchService $service): RedirectResponse
    {
        $this->authorize('manageMatch', $booking);
        $service->inviteByEmail(
            $booking,
            $request->user(),
            $request->validated('emails'),
            $request->validated('message')
        );

        return back()->with('success', config('mail.default') === 'log'
            ? 'Invitation(s) enregistrée(s). Les joueurs ayant un compte à cette adresse la voient dans « Invitations »; configurez SMTP pour envoyer un e-mail aux autres adresses.'
            : 'Invitation(s) enregistrée(s). Les joueurs déjà inscrits reçoivent une notification dans l’application; les autres reçoivent un e-mail.');
    }

    /** Accepte une invitation et inscrit le joueur au match. */
    public function acceptInvitation(MatchInvitation $invitation, MatchService $service): RedirectResponse
    {
        $service->acceptInvitation($invitation, request()->user());

        return redirect()->route('matches.invitations')->with('success', 'Vous avez rejoint le match.');
    }

    /** Refuse une invitation reçue pour un match. */
    public function declineInvitation(MatchInvitation $invitation, MatchService $service): RedirectResponse
    {
        $service->declineInvitation($invitation, request()->user());

        return redirect()->route('matches.invitations')->with('success', 'Invitation refusée.');
    }

    /** Annule une invitation envoyée par le joueur connecté. */
    public function cancelInvitation(MatchInvitation $invitation, MatchService $service): RedirectResponse
    {
        $service->cancelInvitation($invitation, request()->user());

        return back()->with('success', 'Invitation annulée.');
    }
    /** Affiche les matchs ouverts à l'inscription avec les filtres choisis. */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'sport' => ['nullable', 'integer', 'exists:sports,id'],
            'city' => ['nullable', 'integer', 'exists:cities,id'],
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        $matches = Booking::query()
            ->with(['court.club.city', 'court.sport', 'user', 'players'])
            ->withCount('players')
            ->where('is_open', true)
            ->where('status', 'confirmed')
            ->whereDate('date', '>=', today())
            ->whereHas('court', function (Builder $query) use ($filters): void {
                if (isset($filters['sport'])) {
                    $query->where('sport_id', $filters['sport']);
                }
                if (isset($filters['city'])) {
                    $query->whereHas('club', fn (Builder $club) => $club->where('city_id', $filters['city']));
                }
            })
            ->when(isset($filters['date']), fn (Builder $query) => $query->whereDate('date', $filters['date']))
            ->orderBy('date')
            ->orderBy('start_time')
            ->paginate(12)
            ->withQueryString();

        return view('matches.index', [
            'matches' => $matches,
            'filters' => $filters,
            'sports' => Sport::orderBy('name')->get(),
            'cities' => City::orderBy('name')->get(),
            'service' => app(MatchService::class),
        ]);
    }

    /** Ouvre un match à l'inscription sur une réservation existante. */
    public function store(MatchRequest $request, Booking $booking, MatchService $service): RedirectResponse
    {
        $this->authorize('manageMatch', $booking);

        $service->open(
            $booking,
            $request->user(),
            $request->validated('players_present'),
            $request->validated('players_needed'),
            $request->validated('level'),
            $request->validated('match_mode'),
            $request->validated('min_players') !== null ? (int) $request->validated('min_players') : null
        );

        return back()->with('success', 'Match ouvert aux inscriptions.');
    }

    /** Met à jour les paramètres du match associé à une réservation. */
    public function update(MatchRequest $request, Booking $booking, MatchService $service): RedirectResponse
    {
        $this->authorize('manageMatch', $booking);

        $service->open(
            $booking,
            $request->user(),
            $request->validated('players_present'),
            $request->validated('players_needed'),
            $request->validated('level'),
            $request->validated('match_mode'),
            $request->validated('min_players') !== null ? (int) $request->validated('min_players') : null
        );

        return back()->with('success', 'Match mis à jour.');
    }

    /** Ferme les inscriptions au match associé à la réservation. */
    public function destroy(Booking $booking, MatchService $service): RedirectResponse
    {
        $this->authorize('manageMatch', $booking);
        $service->close($booking, request()->user());

        return back()->with('success', 'Match fermé.');
    }

    /** Inscrit le joueur connecté à un match ouvert. */
    public function join(Booking $booking, MatchService $service): RedirectResponse
    {
        abort_unless(request()->user()->isPlayer(), 403);
        $service->join($booking, request()->user());

        return back()->with('success', 'Vous avez rejoint le match.');
    }

    /** Retire le joueur connecté d'un match auquel il participe. */
    public function leave(Booking $booking, MatchService $service): RedirectResponse
    {
        abort_unless(request()->user()->isPlayer(), 403);
        $service->leave($booking, request()->user());

        return back()->with('success', 'Vous avez quitté le match.');
    }
}
