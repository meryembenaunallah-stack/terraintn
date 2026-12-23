<x-app-layout>
    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
        <a href="{{ route('owner.clubs.index') }}" class="font-semibold text-emerald-700">&larr; Mes clubs</a>
        <div class="mt-3 flex flex-wrap items-end justify-between gap-4">
            <div><p class="font-semibold text-emerald-700">{{ $club->city->name }}</p><h1 class="mt-1 text-3xl font-bold text-slate-900">Terrains · {{ $club->name }}</h1></div>
            <a href="{{ route('owner.clubs.courts.create', $club) }}" class="rounded-lg bg-emerald-700 px-5 py-3 font-semibold text-white">Ajouter un terrain</a>
        </div>
        <div class="mt-6 space-y-3">
            @forelse ($courts as $court)
                <article class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5">
                    <div>
                        <h2 class="font-bold text-slate-900">{{ $court->name }} · {{ $court->sport->name }}</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ $court->surface }} · {{ number_format((float) $court->price_per_hour, 3, ',', ' ') }} TND/h · {{ $court->bookings_count }} réservations</p>
                    </div>
                    <div class="flex gap-4 text-sm font-semibold">
                        <a class="text-emerald-700" href="{{ route('owner.clubs.courts.edit', [$club, $court]) }}">Modifier</a>
                        <form method="POST" action="{{ route('owner.clubs.courts.destroy', [$club, $court]) }}" onsubmit="return confirm('Supprimer ce terrain ?')">
                            @csrf
                            @method('DELETE')
                            <button class="text-red-700">Supprimer</button>
                        </form>
                    </div>
                </article>
            @empty
                <p class="rounded-xl bg-slate-100 p-6 text-slate-700">Aucun terrain dans ce club.</p>
            @endforelse
        </div>
        <div class="mt-7">{{ $courts->links() }}</div>
    </div>
</x-app-layout>
