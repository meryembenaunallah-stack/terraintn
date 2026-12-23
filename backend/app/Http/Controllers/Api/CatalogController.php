<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Court;
use App\Services\CatalogService;
use App\Services\SlotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CatalogController extends Controller
{
    /**
     * Fournit les villes, sports et clubs publiés nécessaires aux filtres du catalogue.
     */
    public function referenceData(CatalogService $catalog): JsonResponse
    {
        return response()->json($catalog->referenceData());
    }

    /**
     * Retourne les clubs populaires et récents ainsi que les terrains en promotion.
     */
    public function home(CatalogService $catalog): JsonResponse
    {
        return response()->json($catalog->home());
    }

    /**
     * Recherche et pagine les terrains publiés selon les filtres et le tri demandés.
     */
    public function courts(Request $request, CatalogService $catalog, SlotService $slots): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'integer', 'exists:cities,id'],
            'sport' => ['nullable', 'integer', 'exists:sports,id'],
            'club' => ['nullable', 'integer', 'exists:clubs,id'],
            'surface' => ['nullable', 'string', 'max:40'],
            'min_price' => ['nullable', 'numeric', 'between:20,180'],
            'max_price' => ['nullable', 'numeric', 'between:20,180'],
            'indoor' => ['nullable', 'boolean'],
            'promo' => ['nullable', 'boolean'],
            'available' => ['nullable', 'boolean'],
            'date' => ['required_if:available,1', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'sort' => ['nullable', 'in:price,rating,popular,name,city'],
            'direction' => ['nullable', 'in:asc,desc'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        if (isset($filters['min_price'], $filters['max_price']) && $filters['min_price'] > $filters['max_price']) {
            throw ValidationException::withMessages([
                'max_price' => 'Le prix maximum doit être supérieur ou égal au prix minimum.',
            ]);
        }

        return response()->json($catalog->courts($filters, $slots));
    }

    /**
     * Retourne le détail d'un terrain, ses créneaux sur une semaine et ses avis récents.
     */
    public function court(Court $court, Request $request, CatalogService $catalog, SlotService $slots): JsonResponse
    {
        abort_if($court->club === null || $court->club->trashed() || $court->club->status !== 'published' || ! $court->is_active, 404);
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'booking_id' => ['nullable', 'integer', 'exists:bookings,id'],
        ]);
        $ignoreBookingId = null;

        if (isset($filters['booking_id'])) {
            $booking = Booking::query()->findOrFail($filters['booking_id']);
            $this->authorize('update', $booking);
            abort_unless($booking->court_id === $court->id, 404);
            $ignoreBookingId = $booking->id;
        }

        $date = $filters['date'] ?? today()->toDateString();

        return response()->json($catalog->courtDetails($court, $date, $ignoreBookingId, $slots));
    }
}
