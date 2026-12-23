<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Court;
use App\Services\BookingService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    /** Affiche les réservations des clubs du propriétaire avec filtres par terrain et date. */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'court' => ['nullable', 'integer', 'exists:courts,id'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $bookings = Booking::query()
            ->with(['court.club', 'court.sport', 'user'])
            ->whereHas('court.club', fn (Builder $query) => $query->where('owner_id', $request->user()->id))
            ->when(isset($filters['court']), fn (Builder $query) => $query->where('court_id', $filters['court']))
            ->when(isset($filters['date']), fn (Builder $query) => $query->whereDate('date', $filters['date']))
            ->latest('date')
            ->paginate(12)
            ->withQueryString();

        $courts = Court::query()
            ->whereHas('club', fn (Builder $query) => $query->where('owner_id', $request->user()->id))
            ->orderBy('name')
            ->get();

        return view('owner.bookings.index', compact('bookings', 'courts', 'filters'));
    }

    /** Annule une réservation du propriétaire en enregistrant le motif fourni. */
    public function destroy(Request $request, Booking $booking, BookingService $service): RedirectResponse
    {
        $this->authorize('cancel', $booking);
        abort_unless($request->user()->isOwner(), 403);
        $validated = $request->validate(['cancel_reason' => ['required', 'string', 'max:255']]);
        $service->cancel($booking, $request->user(), $validated['cancel_reason']);

        return back()->with('success', 'Réservation annulée et remboursement fictif effectué.');
    }
}
