<x-app-layout>
    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
        <div class="mb-7">
            <p class="font-semibold text-emerald-700">À vous de jouer</p>
            <h1 class="mt-1 text-3xl font-bold text-slate-900">Trouver un terrain</h1>
        </div>

        <form method="GET" action="{{ route('courts.index') }}" class="mb-8 grid gap-4 rounded-2xl border border-slate-200 bg-white p-5 sm:grid-cols-2 lg:grid-cols-4">
            <label class="text-sm font-medium text-slate-700 sm:col-span-2 lg:col-span-4">Rechercher
                <input class="mt-1 w-full rounded-lg border-slate-300" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Rechercher par nom de sport ou de club">
            </label>
            <label class="text-sm font-medium text-slate-700">Catégorie / sport
                <select class="mt-1 w-full rounded-lg border-slate-300" name="sport">
                    <option value="">Tous les sports</option>
                    @foreach ($sports as $sport)
                        <option value="{{ $sport->id }}" @selected(($filters['sport'] ?? null) == $sport->id)>{{ $sport->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm font-medium text-slate-700">Club
                <select class="mt-1 w-full rounded-lg border-slate-300" name="club">
                    <option value="">Tous les clubs</option>
                    @foreach ($clubs as $club)
                        <option value="{{ $club->id }}" @selected(($filters['club'] ?? null) == $club->id)>{{ $club->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="promo" value="1" @checked(!empty($filters['promo']))> En promotion</label>
            <div class="flex items-end gap-3">
                <a href="{{ route('courts.index') }}" class="font-semibold text-slate-600 hover:text-slate-900">Réinitialiser</a>
            </div>
            <label class="text-sm font-medium text-slate-700">Ville
                <select class="mt-1 w-full rounded-lg border-slate-300" name="city">
                    <option value="">Toutes les villes</option>
                    @foreach ($cities as $city)
                        <option value="{{ $city->id }}" @selected(($filters['city'] ?? null) == $city->id)>{{ $city->name }}</option>
                    @endforeach
                </select>
            </label>
            <label x-data="{ amount: @js((int) ($filters['price_min'] ?? 20)) }" class="text-sm font-medium text-slate-700">Prix minimum du créneau
                <input class="mt-1 w-full" type="range" min="20" max="180" name="price_min" x-model.number="amount" value="{{ $filters['price_min'] ?? 20 }}">
                <span class="text-xs text-slate-500" x-text="amount + ' TND'">{{ $filters['price_min'] ?? 20 }} TND</span>
            </label>
            <label x-data="{ amount: @js((int) ($filters['price_max'] ?? 180)) }" class="text-sm font-medium text-slate-700">Prix maximum du créneau
                <input class="mt-1 w-full" type="range" min="20" max="180" name="price_max" x-model.number="amount" value="{{ $filters['price_max'] ?? 180 }}">
                <span class="text-xs text-slate-500" x-text="amount + ' TND'">{{ $filters['price_max'] ?? 180 }} TND</span>
            </label>
            <label class="text-sm font-medium text-slate-700">Surface
                <select class="mt-1 w-full rounded-lg border-slate-300" name="surface">
                    <option value="">Toutes les surfaces</option>
                    @foreach (['gazon synthétique', 'gazon naturel', 'moquette', 'terre battue', 'résine'] as $surface)
                        <option value="{{ $surface }}" @selected(($filters['surface'] ?? '') === $surface)>{{ ucfirst($surface) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm font-medium text-slate-700">Date de disponibilité
                <input class="mt-1 w-full rounded-lg border-slate-300" type="date" name="date" min="{{ today()->addDay()->toDateString() }}" value="{{ $filters['date'] ?? '' }}">
            </label>
            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="indoor" value="1" @checked(!empty($filters['indoor']))> Couvert</label>
            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="available" value="1" @checked(!empty($filters['available']))>
                Disponible à la date choisie (réservation avec 24 h de préavis)
            </label>
            <label class="text-sm font-medium text-slate-700">Trier par
                <select class="mt-1 w-full rounded-lg border-slate-300" name="sort">
                    @foreach (['name' => 'Nom', 'price' => 'Prix', 'city' => 'Ville', 'rating' => 'Note', 'popular' => 'Réservations'] as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['sort'] ?? 'name') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm font-medium text-slate-700">Ordre
                <select class="mt-1 w-full rounded-lg border-slate-300" name="direction">
                    <option value="asc" @selected(($filters['direction'] ?? 'asc') === 'asc')>Croissant</option>
                    <option value="desc" @selected(($filters['direction'] ?? '') === 'desc')>Décroissant</option>
                </select>
            </label>
            <div class="flex items-end gap-3">
                <button class="rounded-lg bg-emerald-700 px-5 py-2.5 font-semibold text-white hover:bg-emerald-800">Filtrer</button>
            </div>
        </form>

        <p class="mb-4 text-sm text-slate-600">{{ $courts->total() }} terrain(s) trouvé(s)</p>
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($courts as $court)
                <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <a href="{{ route('courts.show', $court) }}" class="block">
                        <div class="relative h-48 bg-emerald-950">
                            <img src="{{ $court->photo_path ? Storage::disk('public')->url($court->photo_path) : asset('images/hero/hero-placeholder.svg') }}" alt="{{ $court->name }}" class="h-full w-full object-cover">
                            @if ($court->promo_percent)
                                <span class="absolute right-3 top-3 rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-900">Promo -{{ $court->promo_percent }} %</span>
                            @endif
                        </div>
                        <div class="p-5">
                            <p class="text-sm font-semibold text-emerald-700">{{ $court->sport->name }}</p>
                            <h2 class="mt-1 text-lg font-bold text-slate-900">{{ $court->name }}</h2>
                            <p class="text-sm text-slate-600">{{ $court->club->name }} · {{ $court->club->city->name }}</p>
                            <p class="mt-4 flex flex-wrap items-baseline gap-2 font-semibold text-slate-800">
                                @php
                                    $slotPrice = (float) $court->price_per_hour * ((int) $court->slot_duration / 60);
                                    $discountedSlotPrice = round(
                                        $slotPrice - round($slotPrice * $court->promo_percent / 100, 3),
                                        3
                                    );
                                @endphp
                                @if ($court->promo_percent)
                                    <del class="text-sm text-slate-500">{{ number_format($slotPrice, 3, ',', ' ') }} TND / créneau</del>
                                    <strong class="text-emerald-800">{{ number_format($discountedSlotPrice, 3, ',', ' ') }} TND / créneau</strong>
                                @else
                                    <span>{{ number_format($slotPrice, 3, ',', ' ') }} TND / créneau</span>
                                @endif
                            </p>
                        </div>
                    </a>
                </article>
            @empty
                <div class="rounded-xl bg-slate-100 p-6 text-slate-700">
                    <p class="font-semibold">Aucun terrain trouvé</p>
                    <p class="mt-1 text-sm">Aucun terrain ne correspond à ces critères. Modifiez les filtres pour élargir votre recherche.</p>
                    <a href="{{ route('courts.index') }}" class="mt-2 inline-flex font-semibold text-emerald-700 hover:text-emerald-900">Réinitialiser la recherche</a>
                </div>
            @endforelse
        </div>
        <div class="mt-8">{{ $courts->links() }}</div>
    </div>
</x-app-layout>
