<x-app-layout>
    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
        <a href="{{ route('courts.index') }}" class="font-semibold text-emerald-700">&larr; Tous les terrains</a>
        <div class="mt-5 grid gap-8 lg:grid-cols-[1fr_0.85fr]">
            <section class="rounded-2xl border border-slate-200 bg-white p-6">
                <p class="font-semibold text-emerald-700">{{ $court->sport->name }}</p>
                <h1 class="mt-2 text-3xl font-bold text-slate-900">{{ $court->name }}</h1>
                <p class="mt-2 text-slate-600">{{ $court->club->name }} · {{ $court->club->city->name }}</p>
                <dl class="mt-6 grid grid-cols-2 gap-4 text-sm">
                    <div><dt class="text-slate-500">Surface</dt><dd class="font-semibold">{{ ucfirst($court->surface) }}</dd></div>
                    @php
                        $slotPrice = (float) $court->price_per_hour * ((int) $court->slot_duration / 60);
                    @endphp
                    <div><dt class="text-slate-500">Tarif du créneau</dt><dd class="font-semibold">{{ number_format($slotPrice, 3, ',', ' ') }} TND</dd></div>
                    <div><dt class="text-slate-500">Durée du créneau</dt><dd class="font-semibold">{{ $court->slot_duration }} minutes</dd></div>
                    <div><dt class="text-slate-500">Horaires</dt><dd class="font-semibold">{{ substr($court->open_time, 0, 5) }} – {{ substr($court->close_time, 0, 5) }}</dd></div>
                    <div><dt class="text-slate-500">Équipements</dt><dd class="font-semibold">{{ $court->is_indoor ? 'Couvert' : 'Extérieur' }}{{ $court->has_lighting ? ', éclairage' : '' }}{{ $court->has_parking ? ', parking' : '' }}</dd></div>
                </dl>
                @if ($court->promo_percent)
                    <p class="mt-5 rounded-lg bg-amber-50 p-3 font-semibold text-amber-900">Promotion de {{ $court->promo_percent }} % de {{ substr($court->promo_from, 0, 5) }} à {{ substr($court->promo_to, 0, 5) }}.</p>
                @endif
                @auth
                    @if (auth()->user()->isPlayer())
                        <form class="mt-5" method="POST" action="{{ route('favorites.store', $court->club) }}">
                            @csrf
                            <button class="font-semibold text-emerald-700">Ajouter {{ $court->club->name }} aux favoris</button>
                        </form>
                    @endif
                @endauth
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-6">
                <h2 class="text-xl font-bold text-slate-900">Créneaux des 7 prochains jours</h2>
                <div class="mt-4 space-y-5">
                    @foreach ($days as $day)
                        <div>
                            <h3 class="font-semibold text-slate-800">{{ $day['date']->locale('fr')->isoFormat('dddd D MMMM') }}</h3>
                            <div class="mt-2 flex flex-wrap gap-2">
                                @forelse ($day['slots'] as $slot)
                                    @if ($slot['available'] && auth()->check() && auth()->user()->isPlayer())
                                        <a class="rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-800" href="{{ route('bookings.create', ['court' => $court, 'date' => $day['date']->toDateString(), 'start_time' => $slot['start_time']]) }}">
                                            {{ $slot['start_time'] }} · {{ number_format($slot['price'], 3, ',', ' ') }} TND
                                        </a>
                                    @elseif ($slot['available'])
                                        <span class="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{{ $slot['start_time'] }} · {{ number_format($slot['price'], 3, ',', ' ') }} TND</span>
                                    @else
                                        <span class="rounded-lg bg-slate-100 px-3 py-2 text-sm text-slate-400 line-through">{{ $slot['start_time'] }}</span>
                                    @endif
                                @empty
                                    <p class="text-sm text-slate-500">Aucun créneau disponible ce jour.</p>
                                @endforelse
                            </div>
                        </div>
                    @endforeach
                </div>
                @guest
                    <a class="mt-5 inline-block font-semibold text-emerald-700" href="{{ route('login') }}">Connectez-vous pour réserver</a>
                @endguest
            </section>
        </div>

        <section class="mt-10">
            <h2 class="text-2xl font-bold text-slate-900">Avis des joueurs</h2>
            @auth
                @if (auth()->user()->isPlayer())
                    @if ($reviewableBooking)
                        <form class="mt-4 flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4" method="POST" action="{{ route('reviews.store', $reviewableBooking) }}">
                            @csrf
                            <label class="text-sm">Note
                                <select class="mt-1 block rounded-lg border-slate-300" name="rating" required>
                                    @for ($rating = 5; $rating >= 1; $rating--)<option value="{{ $rating }}">{{ $rating }} / 5</option>@endfor
                                </select>
                            </label>
                            <label class="min-w-64 flex-1 text-sm">Commentaire
                                <input class="mt-1 block w-full rounded-lg border-slate-300" name="comment" maxlength="2000">
                            </label>
                            <button class="rounded-lg bg-emerald-700 px-4 py-2 font-semibold text-white">Publier l’avis</button>
                        </form>
                    @else
                        <p class="mt-3 text-sm text-slate-600">Vous pouvez noter ce terrain après une réservation terminée, une seule fois par réservation.</p>
                    @endif
                @endif
            @endauth
            <div class="mt-4 space-y-3">
                @forelse ($reviews as $review)
                    <article class="rounded-xl border border-slate-200 bg-white p-4">
                        <div class="flex items-center justify-between gap-3">
                            <p class="font-semibold text-slate-900">{{ $review->booking->user?->name ?? $review->booking->customer_name ?? 'Client' }}</p>
                            <p class="font-bold text-amber-700">{{ $review->rating }}/5 ★</p>
                        </div>
                        @if ($review->comment)<p class="mt-2 text-slate-700">{{ $review->comment }}</p>@endif
                        @if ($review->owner_reply)<p class="mt-3 border-l-2 border-emerald-500 pl-3 text-sm text-slate-600"><strong>Réponse du club :</strong> {{ $review->owner_reply }}</p>@endif
                    </article>
                @empty
                    <p class="text-slate-600">Aucun avis pour ce terrain.</p>
                @endforelse
            </div>
            <div class="mt-5">{{ $reviews->links() }}</div>
        </section>
    </div>
</x-app-layout>
