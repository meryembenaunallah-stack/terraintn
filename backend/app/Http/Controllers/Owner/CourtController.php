<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\CourtRequest;
use App\Models\Club;
use App\Models\Court;
use App\Models\Sport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class CourtController extends Controller
{
    /** Affiche les terrains d'un club que le propriétaire est autorisé à gérer. */
    public function index(Club $club): View
    {
        $this->authorize('manage', $club);
        $courts = $club->courts()->with('sport')->withCount('bookings')->orderBy('name')->paginate(10);

        return view('owner.courts.index', compact('club', 'courts'));
    }

    /** Affiche le formulaire de création d'un terrain pour un club. */
    public function create(Club $club): View
    {
        $this->authorize('manage', $club);

        return view('owner.courts.form', ['club' => $club, 'court' => new Court, 'sports' => Sport::orderBy('name')->get()]);
    }

    /** Crée un terrain dans le club autorisé. */
    public function store(CourtRequest $request, Club $club): RedirectResponse
    {
        $this->authorize('manage', $club);
        $club->courts()->create($request->validated());

        return redirect()->route('owner.clubs.courts.index', $club)->with('success', 'Terrain créé.');
    }

    /** Affiche le formulaire de modification d'un terrain du club. */
    public function edit(Club $club, Court $court): View
    {
        $this->authorize('manage', $club);
        abort_unless($court->club_id === $club->id, 404);

        return view('owner.courts.form', compact('club', 'court') + ['sports' => Sport::orderBy('name')->get()]);
    }

    /** Met à jour un terrain si les changements d'horaires ne gênent aucune réservation future. */
    public function update(CourtRequest $request, Club $club, Court $court): RedirectResponse
    {
        $this->authorize('manage', $club);
        abort_unless($court->club_id === $club->id, 404);

        $scheduleChanged = $request->validated('open_time') !== substr((string) $court->open_time, 0, 5)
            || $request->validated('close_time') !== substr((string) $court->close_time, 0, 5)
            || (int) $request->validated('slot_duration') !== (int) $court->slot_duration;

        if ($scheduleChanged && $court->bookings()->where('status', 'confirmed')->where(function ($query) {
            $query->whereDate('date', '>', today())
                ->orWhere(function ($today) {
                    $today->whereDate('date', today())->where('start_time', '>', now()->format('H:i:s'));
                });
        })->exists()) {
            throw ValidationException::withMessages([
                'court' => 'Les horaires et la durée ne peuvent pas changer tant qu’il existe des réservations à venir.',
            ]);
        }

        $court->update($request->validated());

        return redirect()->route('owner.clubs.courts.index', $club)->with('success', 'Terrain mis à jour.');
    }

    /** Supprime un terrain uniquement s'il n'a pas de réservation confirmée à venir. */
    public function destroy(Club $club, Court $court): RedirectResponse
    {
        $this->authorize('manage', $club);
        abort_unless($court->club_id === $club->id, 404);

        $hasUpcomingBookings = $court->bookings()->where('status', 'confirmed')->where(function ($query) {
            $query->whereDate('date', '>', today())
                ->orWhere(function ($today) {
                    $today->whereDate('date', today())->where('start_time', '>', now()->format('H:i:s'));
                });
        })->exists();

        if ($hasUpcomingBookings) {
            throw ValidationException::withMessages([
                'court' => 'Un terrain avec des réservations à venir ne peut pas être supprimé.',
            ]);
        }

        $court->delete();

        return redirect()->route('owner.clubs.courts.index', $club)->with('success', 'Terrain supprimé.');
    }
}
