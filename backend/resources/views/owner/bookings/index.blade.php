<x-app-layout>
    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
        <p class="font-semibold text-emerald-700">Espace propriétaire</p>
        <h1 class="mt-1 text-3xl font-bold text-slate-900">Réservations reçues</h1>
        <form class="mt-6 grid gap-3 rounded-xl bg-white p-4 sm:grid-cols-3" method="GET" action="{{ route('owner.bookings.index') }}">
            <select class="rounded-lg border-slate-300" name="court">
                <option value="">Tous les terrains</option>
                @foreach ($courts as $court)<option value="{{ $court->id }}" @selected(($filters['court'] ?? null) == $court->id)>{{ $court->club->name }} · {{ $court->name }}</option>@endforeach
            </select>
            <input class="rounded-lg border-slate-300" type="date" name="date" value="{{ $filters['date'] ?? '' }}">
            <button class="rounded-lg bg-emerald-700 px-4 py-2 font-semibold text-white">Filtrer</button>
        </form>
        <div class="mt-6 space-y-3">
            @forelse ($bookings as $booking)
                <article class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5">
                    <div>
                        <h2 class="font-bold text-slate-900">{{ $booking->court->club->name }} · {{ $booking->court->name }}</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ $booking->customer_name ?? $booking->user?->name ?? 'Client' }} · {{ $booking->customer_phone ?? $booking->user?->phone ?? $booking->user?->email }}</p>
                        <p class="mt-1 text-sm text-slate-600">{{ $booking->date->locale('fr')->isoFormat('D MMMM YYYY') }} · {{ substr($booking->start_time, 0, 5) }}–{{ substr($booking->end_time, 0, 5) }} · {{ number_format((float) $booking->price, 3, ',', ' ') }} TND</p>
                        <p class="mt-1 text-xs text-slate-500">Statut : {{ $booking->status === 'cancelled' ? 'Annulée' : ($booking->hasEnded() ? 'Terminée' : 'Confirmée') }}@if ($booking->cancelled_by === 'owner') · Annulée par le club : {{ $booking->cancel_reason }}@endif</p>
                    </div>
                    @if ($booking->status === 'confirmed' && now()->lt($booking->date->copy()->setTimeFromTimeString($booking->start_time)))
                        <form method="POST" action="{{ route('owner.bookings.destroy', $booking) }}" onsubmit="return confirm('Annuler cette réservation et effectuer le remboursement fictif ?')">
                            @csrf
                            @method('DELETE')
                            <label class="sr-only" for="cancel-reason-{{ $booking->id }}">Motif de l’annulation</label>
                            <input id="cancel-reason-{{ $booking->id }}" name="cancel_reason" required maxlength="255" class="rounded-lg border-slate-300" placeholder="Motif de l’annulation">
                            <button class="rounded-lg border border-red-200 px-4 py-2 font-semibold text-red-700">Annuler</button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="rounded-xl bg-slate-100 p-6 text-slate-700">Aucune réservation pour ces critères.</p>
            @endforelse
        </div>
        <div class="mt-7">{{ $bookings->links() }}</div>
    </div>
</x-app-layout>
