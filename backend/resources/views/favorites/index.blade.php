<x-app-layout>
    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
        <p class="font-semibold text-emerald-700">À garder sous la main</p>
        <h1 class="mt-1 text-3xl font-bold text-slate-900">Mes clubs favoris</h1>
        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($clubs as $club)
                <article class="rounded-2xl border border-slate-200 bg-white p-5">
                    <h2 class="text-lg font-bold text-slate-900">{{ $club->name }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $club->city->name }} · {{ $club->address }}</p>
                    <div class="mt-4 flex items-center justify-between">
                        <a class="font-semibold text-emerald-700" href="{{ route('courts.index', ['club' => $club->id]) }}">Voir les terrains</a>
                        <form method="POST" action="{{ route('favorites.destroy', $club) }}">
                            @csrf
                            @method('DELETE')
                            <button class="text-sm font-semibold text-red-700">Retirer</button>
                        </form>
                    </div>
                </article>
            @empty
                <p class="rounded-xl bg-slate-100 p-6 text-slate-700">Vous n’avez pas encore ajouté de club. Découvrez des terrains et enregistrez vos clubs préférés.</p>
            @endforelse
        </div>
        <div class="mt-7">{{ $clubs->links() }}</div>
    </div>
</x-app-layout>
