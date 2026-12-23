<x-app-layout>
    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div><p class="font-semibold text-emerald-700">Espace propriétaire</p><h1 class="mt-1 text-3xl font-bold text-slate-900">Mes clubs</h1></div>
            <a href="{{ route('owner.clubs.create') }}" class="rounded-lg bg-emerald-700 px-5 py-3 font-semibold text-white">Ajouter un club</a>
        </div>
        <div class="mt-6 space-y-4">
            @forelse ($clubs as $club)
                <article class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">{{ $club->name }}</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ $club->city->name }} · {{ $club->courts_count }} terrain(s)</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-4 text-sm font-semibold">
                        <a class="text-emerald-700" href="{{ route('owner.clubs.courts.index', $club) }}">Gérer les terrains</a>
                        <a class="text-emerald-700" href="{{ route('owner.clubs.edit', $club) }}">Modifier</a>
                        @if ($club->can_publish)
                            <form method="POST" action="{{ route('owner.clubs.publish', $club) }}">
                                @csrf
                                <button class="text-emerald-700">Publier</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('owner.clubs.destroy', $club) }}" onsubmit="return confirm('Supprimer ce club ? Les réservations à venir doivent d’abord être annulées.')">
                            @csrf
                            @method('DELETE')
                            <button class="text-red-700">Supprimer</button>
                        </form>
                    </div>
                </article>
            @empty
                <p class="rounded-xl bg-slate-100 p-6 text-slate-700">Vous n’avez pas encore de club. Créez-en un pour ajouter des terrains.</p>
            @endforelse
        </div>
        <div class="mt-7">{{ $clubs->links() }}</div>
    </div>
</x-app-layout>
