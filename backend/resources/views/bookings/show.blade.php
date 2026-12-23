<x-app-layout>
    <div class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
        <div class="rounded-2xl border border-emerald-200 bg-white p-8 shadow-sm">
            <p class="font-semibold text-emerald-700">Paiement simulé confirmé</p>
            <h1 class="mt-2 text-3xl font-bold text-slate-900">Votre réservation est enregistrée</h1>
            <dl class="mt-7 grid gap-4 sm:grid-cols-2">
                <div><dt class="text-sm text-slate-500">Terrain</dt><dd class="font-semibold">{{ $booking->court->club->name }} · {{ $booking->court->name }}</dd></div>
                <div><dt class="text-sm text-slate-500">Sport</dt><dd class="font-semibold">{{ $booking->court->sport->name }}</dd></div>
                <div><dt class="text-sm text-slate-500">Date</dt><dd class="font-semibold">{{ $booking->date->locale('fr')->isoFormat('D MMMM YYYY') }}</dd></div>
                <div><dt class="text-sm text-slate-500">Horaire</dt><dd class="font-semibold">{{ substr($booking->start_time, 0, 5) }} – {{ substr($booking->end_time, 0, 5) }}</dd></div>
                <div><dt class="text-sm text-slate-500">Montant fictif</dt><dd class="font-semibold">{{ number_format((float) $booking->price, 3, ',', ' ') }} TND</dd></div>
                <div><dt class="text-sm text-slate-500">Référence de paiement</dt><dd class="font-mono font-semibold">{{ $booking->payment_ref }}</dd></div>
            </dl>
            <p class="mt-6 rounded-lg bg-slate-50 p-4 text-sm text-slate-600">Aucune donnée bancaire n’a été demandée. Ce paiement est uniquement une simulation.</p>
            <a href="{{ route('bookings.index') }}" class="mt-6 inline-block rounded-lg bg-emerald-700 px-5 py-3 font-semibold text-white">Voir mes réservations</a>
        </div>
    </div>
</x-app-layout>
