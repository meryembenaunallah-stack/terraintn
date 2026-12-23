<x-app-layout>
    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div><p class="font-semibold text-emerald-700">Votre planning</p><h1 class="mt-1 text-3xl font-bold text-slate-900">Mes réservations</h1></div>
            <a href="{{ route('courts.index') }}" class="rounded-lg bg-emerald-700 px-5 py-3 font-semibold text-white">Réserver un terrain</a>
        </div>

        <div class="mt-7 space-y-4">
            @forelse ($bookings as $booking)
                @php
                    $future = $booking->status === 'confirmed' && now()->lt($booking->date->copy()->setTimeFromTimeString($booking->start_time));
                    $status = $booking->status === 'cancelled' ? 'Annulée' : ($booking->hasEnded() ? 'Terminée' : 'Confirmée');
                @endphp
                <article class="rounded-2xl border border-slate-200 bg-white p-5">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p class="text-sm font-semibold text-emerald-700">{{ $booking->court->sport->name }}</p>
                            <h2 class="mt-1 text-xl font-bold text-slate-900">{{ $booking->court->club->name }} · {{ $booking->court->name }}</h2>
                            <p class="mt-1 text-slate-600">{{ $booking->date->locale('fr')->isoFormat('D MMMM YYYY') }} · {{ substr($booking->start_time, 0, 5) }} – {{ substr($booking->end_time, 0, 5) }}</p>
                            <p class="mt-1 text-sm text-slate-600">{{ number_format((float) $booking->price, 3, ',', ' ') }} TND · Réf. {{ $booking->payment_ref }}</p>
                            @if ($booking->is_open)
                                <p class="mt-2 text-sm text-emerald-800">
                                    Match ouvert · {{ max(0, $booking->players_needed - $booking->players_count) }} place(s) restante(s) ·
                                    {{ number_format((float) $booking->price / max(1, $booking->players_present + $booking->players_count), 3, ',', ' ') }} TND/joueur actuellement ·
                                    {{ number_format((float) $booking->price / max(1, $booking->players_present + $booking->players_needed), 3, ',', ' ') }} TND/joueur complet
                                </p>
                            @endif
                        </div>
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-sm font-semibold text-slate-800">{{ $status }}</span>
                    </div>
                    <div class="mt-4 flex flex-wrap gap-4 text-sm font-semibold">
                        <a href="{{ route('bookings.show', $booking) }}" class="text-emerald-700">Voir le reçu</a>
                        @if ($future)
                            @if (now()->lt($booking->date->copy()->setTimeFromTimeString($booking->start_time)->subHours(24)))
                                <a href="{{ route('bookings.edit', $booking) }}" class="text-emerald-700">Déplacer</a>
                            @endif
                            <form method="POST" action="{{ route('bookings.destroy', $booking) }}" onsubmit="return confirm('Annuler cette réservation ?')">
                                @csrf
                                @method('DELETE')
                                <button class="text-red-700">Annuler</button>
                            </form>
                        @endif
                    </div>
                    @if ($future && $booking->user_id === auth()->id())
                        @if ($booking->match_mode !== 'solo')
                            @php
                                $matchTotal = (int) $booking->players_present + (int) $booking->players_needed;
                                $defaultMinPlayers = max(2, (int) ceil($matchTotal * (float) config('terrain.match_min_ratio', 0.8)));
                            @endphp
                            <form class="mt-5 flex flex-wrap items-end gap-3" method="POST" action="{{ route('matches.update', $booking) }}">
                                @csrf
                                @method('PUT')
                                <label class="text-sm text-slate-700">Mode du match
                                    <select class="mt-1 block rounded-lg border-slate-300" name="match_mode" required>
                                        <option value="open" @selected(old('match_mode', $booking->match_mode) === 'open')>Ouvert à tous</option>
                                        <option value="closed" @selected(old('match_mode', $booking->match_mode) === 'closed')>Fermé, sur invitation</option>
                                    </select>
                                    @error('match_mode')<span class="block text-red-700">{{ $message }}</span>@enderror
                                </label>
                                <label class="text-sm text-slate-700">Joueurs déjà présents
                                    <input class="mt-1 block rounded-lg border-slate-300" type="number" name="players_present" min="1" max="{{ $booking->court->sport->max_players - 1 }}" value="{{ old('players_present', $booking->players_present) }}" required>
                                    @error('players_present')<span class="block text-red-700">{{ $message }}</span>@enderror
                                </label>
                                <label class="text-sm text-slate-700">Joueurs recherchés
                                    <input class="mt-1 block rounded-lg border-slate-300" type="number" name="players_needed" min="1" max="{{ $booking->court->sport->max_players - 1 }}" value="{{ old('players_needed', $booking->players_needed) }}" required>
                                    @error('players_needed')<span class="block text-red-700">{{ $message }}</span>@enderror
                                </label>
                                <label class="text-sm text-slate-700">Niveau
                                    <select class="mt-1 block rounded-lg border-slate-300" name="level">
                                        @foreach (['beginner' => 'Débutant', 'intermediate' => 'Intermédiaire', 'advanced' => 'Avancé'] as $value => $label)
                                            <option value="{{ $value }}" @selected(old('level', $booking->level) === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    @error('level')<span class="block text-red-700">{{ $message }}</span>@enderror
                                </label>
                                <label class="text-sm text-slate-700">Minimum de joueurs
                                    <input class="mt-1 block rounded-lg border-slate-300" type="number" name="min_players" min="2" max="{{ $booking->court->sport->max_players }}" value="{{ old('min_players', $booking->min_players ?? $defaultMinPlayers) }}">
                                    @error('min_players')<span class="block text-red-700">{{ $message }}</span>@enderror
                                </label>
                                @php
                                    $sportName = mb_strtolower($booking->court->sport->name);
                                    $sportHint = 'Sport : '.$booking->court->sport->min_players.' à '.$booking->court->sport->max_players.' joueurs au total.';
                                    if (str_contains($sportName, 'padel')) $sportHint = 'Padel : exactement 4 joueurs au total.';
                                    if (str_contains($sportName, 'tennis')) $sportHint = 'Tennis : 2 ou 4 joueurs au total.';
                                @endphp
                                <p class="text-sm text-slate-600 sm:basis-full">{{ $sportHint }}</p>
                                <button class="rounded-lg border border-slate-300 px-4 py-2 font-semibold text-slate-700">Mettre à jour le match</button>
                            </form>
                            @if ($booking->match_mode === 'open')
                                <form class="mt-2" method="POST" action="{{ route('matches.destroy', $booking) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="text-sm font-semibold text-red-700">Fermer le match</button>
                                </form>
                            @endif
                        @else
                            @php
                                $sportName = mb_strtolower($booking->court->sport->name);
                                $sportMinPlayers = (int) $booking->court->sport->min_players;
                                $sportMaxPlayers = (int) $booking->court->sport->max_players;
                                if (str_contains($sportName, 'padel')) {
                                    $defaultTotalPlayers = 4;
                                } elseif (str_contains($sportName, 'tennis')) {
                                    $defaultTotalPlayers = $sportMinPlayers <= 2 && $sportMaxPlayers >= 2 ? 2 : 4;
                                } else {
                                    $defaultTotalPlayers = max(2, $sportMinPlayers);
                                }
                                $defaultTotalPlayers = min($defaultTotalPlayers, $sportMaxPlayers);
                                $initialPlayersPresent = (int) old('players_present', 1);
                                $initialPlayersNeeded = (int) old('players_needed', max(1, $defaultTotalPlayers - $initialPlayersPresent));
                                $defaultMinPlayers = min(
                                    $initialPlayersPresent + $initialPlayersNeeded,
                                    max(2, (int) ceil(($initialPlayersPresent + $initialPlayersNeeded) * (float) config('terrain.match_min_ratio', 0.8)))
                                );
                            @endphp
                            <form class="mt-5 flex flex-wrap items-end gap-3" method="POST" action="{{ route('matches.store', $booking) }}">
                                @csrf
                                <label class="text-sm text-slate-700">Mode du match
                                    <select class="mt-1 block rounded-lg border-slate-300" name="match_mode" required>
                                        <option value="open" @selected(old('match_mode', 'open') === 'open')>Ouvert à tous</option>
                                        <option value="closed" @selected(old('match_mode') === 'closed')>Fermé, sur invitation</option>
                                    </select>
                                    @error('match_mode')<span class="block text-red-700">{{ $message }}</span>@enderror
                                </label>
                                <label class="text-sm text-slate-700">Joueurs déjà présents
                                    <input class="mt-1 block rounded-lg border-slate-300" type="number" name="players_present" min="1" max="{{ $booking->court->sport->max_players - 1 }}" value="{{ $initialPlayersPresent }}" required>
                                    @error('players_present')<span class="block text-red-700">{{ $message }}</span>@enderror
                                </label>
                                <label class="text-sm text-slate-700">Joueurs recherchés
                                    <input class="mt-1 block rounded-lg border-slate-300" type="number" name="players_needed" min="1" max="{{ $booking->court->sport->max_players - 1 }}" value="{{ $initialPlayersNeeded }}" required>
                                    @error('players_needed')<span class="block text-red-700">{{ $message }}</span>@enderror
                                </label>
                                <label class="text-sm text-slate-700">Niveau
                                    <select class="mt-1 block rounded-lg border-slate-300" name="level">
                                        <option value="beginner">Débutant</option>
                                        <option value="intermediate">Intermédiaire</option>
                                        <option value="advanced">Avancé</option>
                                    </select>
                                        @error('level')<span class="block text-red-700">{{ $message }}</span>@enderror
                                </label>
                                <label class="text-sm text-slate-700">Minimum de joueurs
                                    <input class="mt-1 block rounded-lg border-slate-300" type="number" name="min_players" min="2" max="{{ $booking->court->sport->max_players }}" value="{{ old('min_players', $defaultMinPlayers) }}">
                                    @error('min_players')<span class="block text-red-700">{{ $message }}</span>@enderror
                                </label>
                                @php
                                    $sportName = mb_strtolower($booking->court->sport->name);
                                    $sportHint = 'Sport : '.$booking->court->sport->min_players.' à '.$booking->court->sport->max_players.' joueurs au total.';
                                    if (str_contains($sportName, 'padel')) $sportHint = 'Padel : exactement 4 joueurs au total.';
                                    if (str_contains($sportName, 'tennis')) $sportHint = 'Tennis : 2 ou 4 joueurs au total.';
                                @endphp
                                <p class="text-sm text-slate-600 sm:basis-full">{{ $sportHint }}</p>
                                <button class="rounded-lg bg-slate-900 px-4 py-2 font-semibold text-white">Créer le match</button>
                            </form>
                        @endif
                    @endif
                    @if ($future && $booking->match_mode !== 'solo')
                        <div class="mt-5 border-t border-slate-100 pt-4">
                            <h3 class="font-semibold text-slate-900">Invitations</h3>
                            <form class="mt-3 flex flex-wrap items-end gap-3" method="POST" action="{{ route('matches.invitations.store', $booking) }}">
                                @csrf
                                <label class="min-w-64 flex-1 text-sm text-slate-700">E-mails des amis
                                    <input class="mt-1 block w-full rounded-lg border-slate-300" type="text" name="emails" placeholder="ami1@example.tn, ami2@example.tn">
                                    <span class="mt-1 block text-xs text-slate-500">Utilisez l’adresse du compte joueur : les joueurs inscrits reçoivent l’invitation dans l’application.</span>
                                </label>
                                <label class="min-w-64 flex-1 text-sm text-slate-700">Message
                                    <input class="mt-1 block w-full rounded-lg border-slate-300" name="message" maxlength="2000">
                                </label>
                                <button class="rounded-lg border border-emerald-700 px-4 py-2 font-semibold text-emerald-700">Inviter</button>
                            </form>
                            @forelse ($booking->matchInvitations as $invitation)
                                <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-slate-50 p-3 text-sm">
                                    <span>{{ $invitation->invitee_email }} ·
                                        {{ match ($invitation->status) {
                                            'pending' => 'En attente',
                                            'accepted' => 'Acceptée',
                                            'declined' => 'Refusée',
                                            'expired' => 'Expirée',
                                            'cancelled' => 'Annulée',
                                            default => $invitation->status,
                                        } }}
                                    </span>
                                    @if ($invitation->status === 'pending')
                                        <form method="POST" action="{{ route('matches.invitations.cancel', $invitation) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button class="font-semibold text-red-700">Annuler l’invitation</button>
                                        </form>
                                    @endif
                                </div>
                            @empty
                                <p class="mt-3 text-sm text-slate-500">Aucune invitation envoyée.</p>
                            @endforelse
                        </div>
                    @endif
                    @if ($booking->hasEnded())
                        @if ($booking->review)
                            <div class="mt-5 border-t border-slate-100 pt-4">
                                <p class="font-semibold text-slate-900">Votre avis : {{ $booking->review->rating }}/5 ★</p>
                                <form class="mt-3 flex flex-wrap items-end gap-3" method="POST" action="{{ route('reviews.update', $booking->review) }}">
                                    @csrf
                                    @method('PUT')
                                    <label class="text-sm">Note
                                        <select class="mt-1 block rounded-lg border-slate-300" name="rating">
                                            @for ($rating = 1; $rating <= 5; $rating++)
                                                <option value="{{ $rating }}" @selected($booking->review->rating === $rating)>{{ $rating }} / 5</option>
                                            @endfor
                                        </select>
                                    </label>
                                    <label class="min-w-64 flex-1 text-sm">Commentaire
                                        <input class="mt-1 block w-full rounded-lg border-slate-300" name="comment" maxlength="2000" value="{{ $booking->review->comment }}">
                                    </label>
                                    <button class="rounded-lg border border-slate-300 px-4 py-2 font-semibold">Modifier l’avis</button>
                                </form>
                            </div>
                        @else
                            <form class="mt-5 flex flex-wrap items-end gap-3 border-t border-slate-100 pt-4" method="POST" action="{{ route('reviews.store', $booking) }}">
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
                        @endif
                    @endif
                </article>
            @empty
                <p class="rounded-xl bg-slate-100 p-6 text-slate-700">Aucune réservation pour le moment. Choisissez un terrain pour commencer.</p>
            @endforelse
        </div>
        <div class="mt-7">{{ $bookings->links() }}</div>
    </div>
</x-app-layout>
