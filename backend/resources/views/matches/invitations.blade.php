<x-app-layout>
    <div class="mx-auto max-w-5xl px-4 py-10 sm:px-6 lg:px-8">
        <p class="font-semibold text-emerald-700">Mes matchs</p>
        <h1 class="mt-1 text-3xl font-bold text-slate-900">Invitations reçues</h1>

        {{-- Affiche les invitations rattachées au compte ou à l'adresse e-mail du joueur connecté. --}}
        <div class="mt-6 space-y-4">
            @forelse ($invitations as $invitation)
                @php
                    $statusLabel = match ($invitation->status) {
                        'pending' => 'En attente',
                        'accepted' => 'Acceptée',
                        'declined' => 'Refusée',
                        'expired' => 'Expirée',
                        'cancelled' => 'Annulée',
                        default => $invitation->status,
                    };
                @endphp
                <article class="rounded-2xl border border-slate-200 bg-white p-5">
                    @if ($invitation->booking)
                        <p class="text-sm font-semibold text-emerald-700">{{ $invitation->booking->court->sport->name }}</p>
                        <h2 class="mt-1 text-xl font-bold text-slate-900">
                            {{ $invitation->booking->court->club->name }} · {{ $invitation->booking->court->name }}
                        </h2>
                        <p class="mt-1 text-slate-600">
                            {{ $invitation->booking->date->locale('fr')->isoFormat('D MMMM YYYY') }}
                            · {{ substr($invitation->booking->start_time, 0, 5) }}
                            – {{ substr($invitation->booking->end_time, 0, 5) }}
                        </p>
                    @endif
                    @if ($invitation->message)
                        <p class="mt-3 text-sm text-slate-700">Message : {{ $invitation->message }}</p>
                    @endif
                    <p class="mt-3 text-sm font-semibold text-slate-700">Statut : {{ $statusLabel }}</p>

                    @if ($invitation->status === 'pending')
                        <div class="mt-4 flex flex-wrap gap-3">
                            <form method="POST" action="{{ route('matches.invitations.accept', $invitation) }}">
                                @csrf
                                <button class="rounded-lg bg-emerald-700 px-4 py-2 font-semibold text-white">Accepter</button>
                            </form>
                            <form method="POST" action="{{ route('matches.invitations.decline', $invitation) }}">
                                @csrf
                                <button class="rounded-lg border border-slate-300 px-4 py-2 font-semibold text-slate-700">Refuser</button>
                            </form>
                        </div>
                    @endif
                </article>
            @empty
                <p class="rounded-xl bg-slate-100 p-6 text-slate-700">Vous n’avez aucune invitation.</p>
            @endforelse
        </div>
        <div class="mt-7">{{ $invitations->links() }}</div>
    </div>
</x-app-layout>
