<?php

namespace App\Http\Controllers;

use App\Http\Requests\BookingRequest;
use App\Models\Booking;
use App\Models\Court;
use App\Services\BookingService;
use App\Services\MatchService;
use App\Services\SlotService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    /** Affiche les réservations du joueur connecté. */
    public function index(Request $request): View
    {
        $bookings = $request->user()->bookings()
            ->with(['court.club.city', 'court.sport', 'review', 'matchInvitations'])
            ->withCount('players')
            ->latest('date')
            ->paginate(10);

        return view('bookings.index', compact('bookings'));
    }

    /** Prépare la réservation d'un terrain et affiche les créneaux disponibles. */
    public function create(Court $court, Request $request, SlotService $slots): View
    {
        $court->load(['club.city', 'sport']);
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => ['nullable', 'date_format:H:i', 'required_with:date'],
        ]);
        $days = collect(range(0, 6))
            ->map(function (int $offset) use ($court, $slots, $filters) {
                $date = today()->addDays($offset);

                if (isset($filters['date']) && $date->toDateString() !== $filters['date']) {
                    return null;
                }

                return ['date' => $date, 'slots' => $slots->slotsFor($court, $date, includeUnavailable: false)];
            })
            ->filter()
            ->values();
        $selectedSlot = null;

        if (isset($filters['start_time'])) {
            $selectedSlot = $slots->findAvailableSlot($court, $filters['date'], $filters['start_time']);

            if ($selectedSlot === null) {
                throw ValidationException::withMessages([
                    'start_time' => 'Ce créneau vient d’être réservé. Choisissez-en un autre.',
                ]);
            }
        }

        return view('bookings.create', compact('court', 'days', 'filters', 'selectedSlot'));
    }

    /** Crée la réservation et, dans la même transaction, configure le match et ses invitations éventuelles. */
    public function store(BookingRequest $request, BookingService $service, MatchService $matches): RedirectResponse
    {
        $court = Court::query()->findOrFail($request->validated('court_id'));
        abort_unless($court->club?->status === 'published' && $court->is_active, 404);
        $matchMode = $request->validated('match_mode')
            ?? ($request->boolean('is_open') ? 'open' : 'solo');
        $hasMatch = $matchMode !== 'solo';

        return DB::transaction(function () use ($request, $service, $matches, $court, $matchMode, $hasMatch): RedirectResponse {
            $booking = $service->book(
                $court,
                $request->user(),
                $request->validated('date'),
                $request->validated('start_time'),
                $hasMatch,
                $hasMatch ? (int) $request->validated('players_present') : null,
                $hasMatch ? (int) $request->validated('players_needed') : null,
                $hasMatch ? $request->validated('level') : null,
                $matchMode,
                $request->validated('min_players') ? (int) $request->validated('min_players') : null
            );
            $emails = $request->validated('match_emails') ?? [];
            if ($emails !== [] && $booking->match_mode !== 'solo') {
                // Une invitation invalide fait échouer la transaction et annule aussi la réservation.
                $matches->inviteByEmail($booking, $request->user(), $emails);
            }

            return redirect()->route('bookings.show', $booking)->with('success', 'Réservation confirmée. Paiement simulé accepté.');
        });
    }

    /** Affiche le détail d'une réservation après vérification des droits du joueur. */
    public function show(Booking $booking): View
    {
        $this->authorize('view', $booking);
        $booking->load(['court.club.city', 'court.sport', 'user', 'players']);

        return view('bookings.show', compact('booking'));
    }

    /** Affiche les créneaux disponibles pour modifier une réservation existante. */
    public function edit(Request $request, Booking $booking, SlotService $slots): View
    {
        $this->authorize('update', $booking);
        $booking->load(['court.club.city', 'court.sport']);
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => ['nullable', 'date_format:H:i', 'required_with:date'],
        ]);
        $days = collect(range(0, 6))
            ->map(function (int $offset) use ($booking, $slots, $filters) {
                $date = today()->addDays($offset);

                if (isset($filters['date']) && $date->toDateString() !== $filters['date']) {
                    return null;
                }

                return [
                    'date' => $date,
                    'slots' => $slots->slotsFor(
                        $booking->court,
                        $date,
                        includeUnavailable: false,
                        ignoreBookingId: $booking->id
                    ),
                ];
            })
            ->filter()
            ->values();
        $selectedSlot = null;

        if (isset($filters['start_time'])) {
            $selectedSlot = $slots->findAvailableSlot(
                $booking->court,
                $filters['date'],
                $filters['start_time'],
                $booking->id
            );

            if ($selectedSlot === null) {
                throw ValidationException::withMessages([
                    'start_time' => 'Ce créneau vient d’être réservé. Choisissez-en un autre.',
                ]);
            }
        }

        return view('bookings.edit', compact('booking', 'days', 'filters', 'selectedSlot'));
    }

    /** Déplace une réservation et recalcule son prix via le service métier. */
    public function update(BookingRequest $request, Booking $booking, BookingService $service): RedirectResponse
    {
        $this->authorize('update', $booking);
        $service->reschedule($booking, $request->validated('date'), $request->validated('start_time'));

        return redirect()->route('bookings.index')->with('success', 'Réservation déplacée et prix recalculé.');
    }

    /** Annule une réservation appartenant au joueur connecté. */
    public function destroy(Request $request, Booking $booking, BookingService $service): RedirectResponse
    {
        $this->authorize('cancel', $booking);
        $service->cancel($booking, $request->user());

        return redirect()->route('bookings.index')->with('success', 'Réservation annulée et remboursement fictif effectué.');
    }
}
