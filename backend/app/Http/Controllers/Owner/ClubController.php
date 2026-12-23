<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClubRequest;
use App\Models\City;
use App\Models\Club;
use App\Services\ClubService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ClubController extends Controller
{
    /** Affiche les clubs du propriétaire et indique lesquels peuvent être publiés. */
    public function index(Request $request, ClubService $service): View
    {
        $clubs = $request->user()->clubs()
            ->with('city')
            ->withCount([
                'courts',
                'courts as active_courts_count' => fn ($courts) => $courts->where('is_active', true),
            ])
            ->orderBy('name')
            ->paginate(10);
        $clubs->getCollection()->each(function (Club $club) use ($service): void {
            $club->setAttribute('can_publish', $service->canPublish($club));
        });

        return view('owner.clubs.index', compact('clubs'));
    }

    /** Affiche le formulaire de création d'un club. */
    public function create(): View
    {
        return view('owner.clubs.form', ['club' => new Club, 'cities' => City::orderBy('name')->get()]);
    }

    /** Crée un brouillon de club à partir des informations validées. */
    public function store(ClubRequest $request, ClubService $service): RedirectResponse
    {
        $service->createDraft($request->user(), $request->validated());

        return redirect()->route('owner.clubs.index')->with('success', 'Club créé.');
    }

    /** Publie un club lorsque les règles métier l'autorisent. */
    public function publish(Club $club, ClubService $service): RedirectResponse
    {
        $this->authorize('manage', $club);
        $service->publish($club);

        return redirect()->route('owner.clubs.index')->with('success', 'Club publié.');
    }

    /** Affiche le formulaire de modification d'un club autorisé. */
    public function edit(Club $club): View
    {
        $this->authorize('manage', $club);

        return view('owner.clubs.form', ['club' => $club, 'cities' => City::orderBy('name')->get()]);
    }

    /** Enregistre les modifications d'un club appartenant au propriétaire. */
    public function update(ClubRequest $request, Club $club): RedirectResponse
    {
        $this->authorize('manage', $club);
        $club->update($request->validated());

        return redirect()->route('owner.clubs.index')->with('success', 'Club mis à jour.');
    }

    /** Supprime un club s'il ne possède aucune réservation confirmée à venir. */
    public function destroy(Club $club): RedirectResponse
    {
        $this->authorize('manage', $club);
        $hasUpcomingBookings = $club->courts()->whereHas('bookings', fn ($query) => $query
            ->where('status', 'confirmed')
            ->where(function ($future) {
                $future->whereDate('date', '>', today())
                    ->orWhere(function ($today) {
                        $today->whereDate('date', today())->where('start_time', '>', now()->format('H:i:s'));
                    });
            }))->exists();

        if ($hasUpcomingBookings) {
            throw ValidationException::withMessages([
                'club' => 'Un club avec des réservations à venir ne peut pas être supprimé.',
            ]);
        }

        $club->delete();

        return redirect()->route('owner.clubs.index')->with('success', 'Club supprimé.');
    }
}
