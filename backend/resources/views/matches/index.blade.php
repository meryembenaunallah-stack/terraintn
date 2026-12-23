<x-app-layout>
    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
        <p class="font-semibold text-emerald-700">Jouez à plusieurs</p>
        <h1 class="mt-1 text-3xl font-bold text-slate-900">Matchs ouverts</h1>
        <form class="mt-6 grid gap-3 rounded-xl bg-white p-4 sm:grid-cols-4" method="GET" action="{{ route('matches.index') }}">
            <select class="rounded-lg border-slate-300" name="sport">
                <option value="">Tous les sports</option>
                @foreach ($sports as $sport)<option value="{{ $sport->id }}" @selected(($filters['sport'] ?? null) == $sport->id)>{{ $sport->name }}</option>@endforeach
            </select>
            <select class="rounded-lg border-slate-300" name="city">
                <option value="">Toutes les villes</option>
                @foreach ($cities as $city)<option value="{{ $city->id }}" @selected(($filters['city'] ?? null) == $city->id)>{{ $city->name }}</option>@endforeach
            </select>
            <input class="rounded-lg border-slate-300" type="date" name="date" min="{{ today()->toDateString() }}" value="{{ $filters['date'] ?? '' }}">
            <button class="rounded-lg bg-emerald-700 px-4 py-2 font-semibold text-white">Filtrer les matchs</button>
        </form>

        <div class="mt-6 grid gap-4 md:grid-cols-2">
            @forelse ($matches as $match)
                @php($joined = $match->players->contains('id', auth()->id()))
                <article class="rounded-2xl border border-slate-200 bg-white p-5">
                    <p class="text-sm font-semibold text-emerald-700">{{ $match->court->sport->name }} · {{ $match->court->club->city->name }}</p>
                    <h2 class="mt-1 text-xl font-bold text-slate-900">{{ $match->court->club->name }} · {{ $match->court->name }}</h2>
                    <p class="mt-2 text-slate-600">{{ $match->date->locale('fr')->isoFormat('D MMMM YYYY') }} · {{ substr($match->start_time, 0, 5) }}</p>
                    <p class="mt-1 text-sm text-slate-600">Niveau : {{ ['beginner' => 'Débutant', 'intermediate' => 'Intermédiaire', 'advanced' => 'Avancé'][$match->level] ?? '' }} · {{ max(0, $match->players_needed - $match->players_count) }} place(s) restante(s)</p>
                    <p class="mt-2 font-semibold text-slate-900">
                        {{ number_format((float) $match->price / max(1, $match->players_present + $match->players_count), 3, ',', ' ') }} TND/joueur actuellement ·
                        {{ number_format((float) $match->price / max(1, $match->players_present + $match->players_needed), 3, ',', ' ') }} TND/joueur à équipe complète
                    </p>
                    @if (auth()->id() !== $match->user_id && ! $joined && $match->players_count < $match->players_needed)
                        <form class="mt-4" method="POST" action="{{ route('matches.join', $match) }}">
                            @csrf
                            <button class="rounded-lg bg-emerald-700 px-4 py-2 font-semibold text-white">Rejoindre</button>
                        </form>
                    @elseif ($joined)
                        <form class="mt-4" method="POST" action="{{ route('matches.leave', $match) }}">
                            @csrf
                            @method('DELETE')
                            <button class="rounded-lg border border-slate-300 px-4 py-2 font-semibold">Quitter le match</button>
                        </form>
                    @elseif (auth()->id() === $match->user_id)
                        <p class="mt-4 text-sm text-slate-500">Votre match</p>
                    @else
                        <p class="mt-4 text-sm text-slate-500">Match complet</p>
                    @endif
                </article>
            @empty
                <p class="rounded-xl bg-slate-100 p-6 text-slate-700">Aucun match ne correspond à ces filtres.</p>
            @endforelse
        </div>
        <div class="mt-7">{{ $matches->links() }}</div>
    </div>
</x-app-layout>
