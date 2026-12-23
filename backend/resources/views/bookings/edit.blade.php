<x-app-layout>
    <div class="mx-auto max-w-5xl px-4 py-10 sm:px-6 lg:px-8">
        <a href="{{ route('bookings.index') }}" class="font-semibold text-emerald-700">&larr; Mes réservations</a>
        <h1 class="mt-3 text-3xl font-bold text-slate-900">Déplacer la réservation</h1>
        <p class="mt-2 text-slate-600">{{ $booking->court->club->name }} · {{ $booking->court->name }} · prix actuel {{ number_format((float) $booking->price, 3, ',', ' ') }} TND</p>
        <p class="mt-1 text-sm text-slate-500">Le prix recalculé sera affiché avant confirmation.</p>
        @if ($selectedSlot)
            <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6">
                <h2 class="text-xl font-bold text-slate-900">Récapitulatif du nouveau créneau</h2>
                <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div><dt class="text-sm text-slate-500">Date</dt><dd class="font-semibold">{{ \Carbon\Carbon::parse($filters['date'])->locale('fr')->isoFormat('dddd D MMMM YYYY') }}</dd></div>
                    <div><dt class="text-sm text-slate-500">Créneau</dt><dd class="font-semibold">{{ $selectedSlot['start_time'] }} – {{ $selectedSlot['end_time'] }}</dd></div>
                    <div><dt class="text-sm text-slate-500">Prix normal</dt><dd class="font-semibold">{{ number_format($selectedSlot['regular_price'], 3, ',', ' ') }} TND</dd></div>
                    <div><dt class="text-sm text-slate-500">Remise</dt><dd class="font-semibold">−{{ number_format($selectedSlot['discount'], 3, ',', ' ') }} TND</dd></div>
                    <div><dt class="text-sm text-slate-500">Ancien prix</dt><dd class="font-semibold">{{ number_format((float) $booking->price, 3, ',', ' ') }} TND</dd></div>
                    <div><dt class="text-sm text-slate-500">Nouveau prix</dt><dd class="text-xl font-extrabold text-emerald-800">{{ number_format($selectedSlot['price'], 3, ',', ' ') }} TND</dd></div>
                </dl>
                <form class="mt-6 flex flex-wrap gap-3" method="POST" action="{{ route('bookings.update', $booking) }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="date" value="{{ $filters['date'] }}">
                    <input type="hidden" name="start_time" value="{{ $selectedSlot['start_time'] }}">
                    <button class="rounded-lg bg-emerald-700 px-5 py-3 font-semibold text-white">Confirmer le déplacement</button>
                    <a class="rounded-lg border border-slate-300 px-5 py-3 font-semibold text-slate-700" href="{{ route('bookings.edit', $booking) }}">Choisir un autre créneau</a>
                </form>
            </section>
        @else
            <div class="mt-6 space-y-6">
                @forelse ($days as $day)
                    <section class="rounded-2xl border border-slate-200 bg-white p-5">
                        <h2 class="font-bold text-slate-900">{{ $day['date']->locale('fr')->isoFormat('dddd D MMMM YYYY') }}</h2>
                        <div class="mt-4 flex flex-wrap gap-2">
                            @forelse ($day['slots'] as $slot)
                                <a class="rounded-lg bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-900 hover:bg-emerald-100" href="{{ route('bookings.edit', ['booking' => $booking, 'date' => $day['date']->toDateString(), 'start_time' => $slot['start_time']]) }}">
                                    {{ $slot['start_time'] }} · {{ number_format($slot['price'], 3, ',', ' ') }} TND
                                </a>
                            @empty
                                <p class="text-sm text-slate-600">Aucun créneau disponible.</p>
                            @endforelse
                        </div>
                    </section>
                @empty
                    <p class="rounded-xl bg-slate-100 p-6 text-slate-700">Aucun créneau disponible à cette date.</p>
                @endforelse
            </div>
        @endif
    </div>
</x-app-layout>
