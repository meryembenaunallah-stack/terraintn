<?php

namespace App\Http\Controllers;

use App\Models\Club;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    /** Affiche les clubs favoris du joueur connecté. */
    public function index(Request $request): View
    {
        $clubs = $request->user()->favoriteClubs()->with('city')->orderBy('clubs.name')->paginate(12);

        return view('favorites.index', compact('clubs'));
    }

    /** Ajoute aux favoris un club publié possédant au moins un terrain actif. */
    public function store(Club $club, Request $request): RedirectResponse
    {
        abort_unless($request->user()->isPlayer(), 403);
        abort_unless(
            $club->status === 'published'
            && $club->courts()->where('is_active', true)->exists(),
            404
        );
        $request->user()->favoriteClubs()->syncWithoutDetaching([$club->id]);

        return back()->with('success', 'Club ajouté aux favoris.');
    }

    /** Retire un club des favoris du joueur connecté. */
    public function destroy(Club $club, Request $request): RedirectResponse
    {
        abort_unless($request->user()->isPlayer(), 403);
        $request->user()->favoriteClubs()->detach($club->id);

        return back()->with('success', 'Club retiré des favoris.');
    }
}
