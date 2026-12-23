<x-app-layout>
    <div class="mx-auto max-w-5xl px-4 py-10 sm:px-6 lg:px-8">
        <p class="font-semibold text-emerald-700">Réservation et paiement simulé</p>
        <h1 class="mt-1 text-3xl font-bold text-slate-900">Choisir un créneau</h1>
        <p class="mt-2 text-slate-600">{{ $court->club->name }} · {{ $court->name }} · {{ $court->sport->name }}</p>
        @if ($selectedSlot)
            <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6">
                <h2 class="text-xl font-bold text-slate-900">Récapitulatif avant confirmation</h2>
                <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div><dt class="text-sm text-slate-500">Date</dt><dd class="font-semibold">{{ \Carbon\Carbon::parse($filters['date'])->locale('fr')->isoFormat('dddd D MMMM YYYY') }}</dd></div>
                    <div><dt class="text-sm text-slate-500">Créneau</dt><dd class="font-semibold">{{ $selectedSlot['start_time'] }} – {{ $selectedSlot['end_time'] }}</dd></div>
                    <div><dt class="text-sm text-slate-500">Prix normal</dt><dd class="font-semibold">{{ number_format($selectedSlot['regular_price'], 3, ',', ' ') }} TND</dd></div>
                    <div><dt class="text-sm text-slate-500">Remise</dt><dd class="font-semibold">−{{ number_format($selectedSlot['discount'], 3, ',', ' ') }} TND</dd></div>
                    <div class="sm:col-span-2"><dt class="text-sm text-slate-500">Total — paiement simulé</dt><dd class="text-2xl font-extrabold text-emerald-800">{{ number_format($selectedSlot['price'], 3, ',', ' ') }} TND</dd></div>
                </dl>
                <form class="mt-6 flex flex-wrap gap-3" method="POST" action="{{ route('bookings.store') }}">
                    @csrf
                    <input type="hidden" name="court_id" value="{{ $court->id }}">
                    <input type="hidden" name="date" value="{{ $filters['date'] }}">
                    <input type="hidden" name="start_time" value="{{ $selectedSlot['start_time'] }}">
                    @php
                        $sportName = mb_strtolower($court->sport->name);
                        $sportMinPlayers = (int) $court->sport->min_players;
                        $sportMaxPlayers = (int) $court->sport->max_players;
                        if (str_contains($sportName, 'padel')) {
                            $defaultTotalPlayers = 4;
                        } elseif (str_contains($sportName, 'tennis')) {
                            $defaultTotalPlayers = $sportMinPlayers <= 2 && $sportMaxPlayers >= 2 ? 2 : 4;
                        } else {
                            $defaultTotalPlayers = max(2, $sportMinPlayers);
                        }
                        $defaultTotalPlayers = min($defaultTotalPlayers, $sportMaxPlayers);
                        $defaultPlayersPresent = 1;
                        $defaultPlayersNeeded = max(1, $defaultTotalPlayers - $defaultPlayersPresent);
                        $defaultMinPlayers = min(
                            $defaultTotalPlayers,
                            max(2, (int) ceil($defaultTotalPlayers * (float) config('terrain.match_min_ratio', 0.8)))
                        );
                    @endphp
                    <fieldset
                        class="w-full space-y-3 rounded-xl border border-slate-200 p-4"
                        x-data="{ isOpen: @js((string) old('is_open', '0')), matchMode: @js(old('match_mode', 'open')) }"
                    >
                        <legend class="px-1 font-semibold text-slate-900">Votre équipe</legend>
                        <label class="flex items-start gap-3">
                            <input class="mt-1" type="radio" name="is_open" value="0" x-model="isOpen">
                            <span><strong>J’ai mon équipe</strong><span class="block text-sm text-slate-600">Réservation privée, sans nombre de joueurs à renseigner.</span></span>
                        </label>
                        <label class="flex items-start gap-3">
                            <input class="mt-1" type="radio" name="is_open" value="1" x-model="isOpen">
                            <span><strong>Je cherche des joueurs</strong><span class="block text-sm text-slate-600">Ouvrir cette réservation aux inscriptions.</span></span>
                        </label>
                        @error('is_open')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                        <div class="grid gap-3 sm:grid-cols-3" x-show="isOpen === '1'" x-cloak>
                            <fieldset class="sm:col-span-3 space-y-2">
                                <legend class="text-sm font-medium text-slate-700">Mode d’inscription</legend>
                                <label class="mr-5 inline-flex items-center gap-2 text-sm">
                                    <input type="radio" name="match_mode" value="open" x-model="matchMode" :disabled="isOpen !== '1'">
                                    Match ouvert : tout joueur peut rejoindre
                                </label>
                                <label class="inline-flex items-center gap-2 text-sm">
                                    <input type="radio" name="match_mode" value="closed" x-model="matchMode" :disabled="isOpen !== '1'">
                                    Match fermé : seulement les joueurs invités
                                </label>
                            </fieldset>
                            <label class="text-sm font-medium text-slate-700">Joueurs déjà présents
                                <input class="mt-1 block w-full rounded-lg border-slate-300" type="number" name="players_present" min="1" max="{{ $court->sport->max_players - 1 }}" value="{{ old('players_present', $defaultPlayersPresent) }}" :required="isOpen === '1'" :disabled="isOpen !== '1'">
                                @error('players_present')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
                            </label>
                            <label class="text-sm font-medium text-slate-700">Joueurs recherchés
                                <input class="mt-1 block w-full rounded-lg border-slate-300" type="number" name="players_needed" min="1" max="{{ $court->sport->max_players - 1 }}" value="{{ old('players_needed', $defaultPlayersNeeded) }}" :required="isOpen === '1'" :disabled="isOpen !== '1'">
                                @error('players_needed')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
                            </label>
                            <label class="text-sm font-medium text-slate-700">Niveau
                                <select class="mt-1 block w-full rounded-lg border-slate-300" name="level" :required="isOpen === '1'" :disabled="isOpen !== '1'">
                                    <option value="beginner" @selected(old('level', 'beginner') === 'beginner')>Débutant</option>
                                    <option value="intermediate" @selected(old('level') === 'intermediate')>Intermédiaire</option>
                                    <option value="advanced" @selected(old('level') === 'advanced')>Avancé</option>
                                </select>
                                @error('level')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
                            </label>
                            <label class="text-sm font-medium text-slate-700">Minimum de joueurs pour confirmer
                                <input class="mt-1 block w-full rounded-lg border-slate-300" type="number" name="min_players" min="2" max="{{ $court->sport->max_players }}" value="{{ old('min_players', $defaultMinPlayers) }}" :required="isOpen === '1'" :disabled="isOpen !== '1'">
                                @error('min_players')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
                            </label>
                            {{-- Ces adresses sont transmises à BookingController puis traitées par MatchService. --}}
                            <label class="text-sm font-medium text-slate-700 sm:col-span-2">Inviter des amis par e-mail (optionnel)
                                <input class="mt-1 block w-full rounded-lg border-slate-300" type="text" name="match_emails" placeholder="ami1@example.tn, ami2@example.tn" :disabled="isOpen !== '1'">
                                <span class="text-xs text-slate-500">Les adresses peuvent être séparées par des virgules.</span>
                            </label>
                            @php
                                $sportName = mb_strtolower($court->sport->name);
                                $sportHint = 'Capacité de ce sport : '.$court->sport->min_players.' à '.$court->sport->max_players.' joueurs au total.';
                                if (str_contains($sportName, 'padel')) $sportHint = 'Le padel compte exactement 4 joueurs au total.';
                                if (str_contains($sportName, 'tennis')) $sportHint = 'Le tennis compte 2 ou 4 joueurs au total.';
                            @endphp
                            <p class="text-sm text-slate-600 sm:col-span-3">{{ $sportHint }}</p>
                        </div>
                    </fieldset>
                    <button class="rounded-lg bg-emerald-700 px-5 py-3 font-semibold text-white hover:bg-emerald-800">Confirmer et payer (simulation)</button>
                    <a class="rounded-lg border border-slate-300 px-5 py-3 font-semibold text-slate-700" href="{{ route('bookings.create', $court) }}">Choisir un autre créneau</a>
                </form>
                <p class="mt-4 text-sm text-slate-500">Aucune donnée bancaire n’est demandée.</p>
            </section>
        @else
            <div class="mt-6 space-y-6">
                @forelse ($days as $day)
                    <section class="rounded-2xl border border-slate-200 bg-white p-5">
                        <h2 class="font-bold text-slate-900">{{ $day['date']->locale('fr')->isoFormat('dddd D MMMM YYYY') }}</h2>
                        <div class="mt-4 flex flex-wrap gap-2">
                            @forelse ($day['slots'] as $slot)
                                <a class="rounded-lg bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-900 hover:bg-emerald-100" href="{{ route('bookings.create', ['court' => $court, 'date' => $day['date']->toDateString(), 'start_time' => $slot['start_time']]) }}">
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
