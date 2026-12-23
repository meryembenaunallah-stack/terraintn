<?php

namespace App\Http\Controllers;

use App\Models\Club;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

class HomeController extends Controller
{
    /** Prépare la page d'accueil avec les clubs populaires et récemment ajoutés. */
    public function __invoke(): View
    {
        $popularClubs = Club::query()
            ->where('status', 'published')
            ->whereHas('courts', fn (Builder $courts) => $courts->where('is_active', true))
            ->with('city')
            ->withCount(['bookings as bookings_count' => fn (Builder $bookings) => $bookings
                ->where('bookings.status', 'confirmed')])
            ->orderByDesc('bookings_count')
            ->orderBy('clubs.id')
            ->limit(6)
            ->get();

        $newClubs = Club::query()
            ->where('status', 'published')
            ->whereHas('courts', fn (Builder $courts) => $courts->where('is_active', true))
            ->with(['city'])
            ->latest()
            ->limit(6)
            ->get();

        return view('home', compact('popularClubs', 'newClubs'));
    }
}
