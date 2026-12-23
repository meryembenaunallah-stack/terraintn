<x-app-layout>
    <div class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
        <a href="{{ route('owner.clubs.courts.index', $club) }}" class="font-semibold text-emerald-700">&larr; Terrains du club</a>
        <h1 class="mt-3 text-3xl font-bold text-slate-900">{{ $court->exists ? 'Modifier le terrain' : 'Créer un terrain' }}</h1>
        <form class="mt-6 grid gap-5 rounded-2xl border border-slate-200 bg-white p-6 sm:grid-cols-2" method="POST" action="{{ $court->exists ? route('owner.clubs.courts.update', [$club, $court]) : route('owner.clubs.courts.store', $club) }}">
            @csrf
            @if ($court->exists) @method('PUT') @endif
            <label class="text-sm font-medium text-slate-700">Nom du terrain
                <input class="mt-1 w-full rounded-lg border-slate-300" name="name" maxlength="80" value="{{ old('name', $court->name) }}" required>
                @error('name')<span class="text-red-700">{{ $message }}</span>@enderror
            </label>
            <label class="text-sm font-medium text-slate-700">Sport
                <select class="mt-1 w-full rounded-lg border-slate-300" name="sport_id" required>
                    @foreach ($sports as $sport)<option value="{{ $sport->id }}" @selected(old('sport_id', $court->sport_id) == $sport->id)>{{ $sport->name }}</option>@endforeach
                </select>
                @error('sport_id')<span class="text-red-700">{{ $message }}</span>@enderror
            </label>
            <label class="text-sm font-medium text-slate-700">Surface
                <select class="mt-1 w-full rounded-lg border-slate-300" name="surface" required>
                    @foreach (['gazon synthétique', 'gazon naturel', 'moquette', 'terre battue', 'résine'] as $surface)<option value="{{ $surface }}" @selected(old('surface', $court->surface) === $surface)>{{ ucfirst($surface) }}</option>@endforeach
                </select>
                @error('surface')<span class="text-red-700">{{ $message }}</span>@enderror
            </label>
            <label class="text-sm font-medium text-slate-700">Prix par heure (20–120 TND)
                <input class="mt-1 w-full rounded-lg border-slate-300" name="price_per_hour" type="number" step="0.001" min="20" max="120" value="{{ old('price_per_hour', $court->price_per_hour) }}" required>
                @error('price_per_hour')<span class="text-red-700">{{ $message }}</span>@enderror
            </label>
            <label class="text-sm font-medium text-slate-700">Ouverture
                <input class="mt-1 w-full rounded-lg border-slate-300" name="open_time" type="time" value="{{ old('open_time', $court->open_time ? substr($court->open_time, 0, 5) : '08:00') }}" required>
                @error('open_time')<span class="text-red-700">{{ $message }}</span>@enderror
            </label>
            <label class="text-sm font-medium text-slate-700">Fermeture
                <input class="mt-1 w-full rounded-lg border-slate-300" name="close_time" type="time" value="{{ old('close_time', $court->close_time ? substr($court->close_time, 0, 5) : '22:00') }}" required>
                @error('close_time')<span class="text-red-700">{{ $message }}</span>@enderror
            </label>
            <label class="text-sm font-medium text-slate-700">Durée du créneau
                <select class="mt-1 w-full rounded-lg border-slate-300" name="slot_duration" required>
                    <option value="60" @selected(old('slot_duration', $court->slot_duration) == 60)>60 minutes</option>
                    <option value="90" @selected(old('slot_duration', $court->slot_duration) == 90)>90 minutes</option>
                </select>
                @error('slot_duration')<span class="text-red-700">{{ $message }}</span>@enderror
            </label>
            <div class="space-y-2 self-end text-sm text-slate-700">
                <label class="flex items-center gap-2"><input type="checkbox" name="is_indoor" value="1" @checked(old('is_indoor', $court->is_indoor))> Couvert</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="has_lighting" value="1" @checked(old('has_lighting', $court->has_lighting))> Éclairage</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="has_parking" value="1" @checked(old('has_parking', $court->has_parking))> Parking</label>
            </div>
            <div class="sm:col-span-2">
                <h2 class="font-semibold text-slate-900">Promotion en heures creuses (facultative)</h2>
                <div class="mt-2 grid gap-4 sm:grid-cols-3">
                    <label class="text-sm text-slate-700">Remise (5–50 %)<input class="mt-1 w-full rounded-lg border-slate-300" type="number" name="promo_percent" min="5" max="50" value="{{ old('promo_percent', $court->promo_percent) }}"></label>
                    <label class="text-sm text-slate-700">Début<input class="mt-1 w-full rounded-lg border-slate-300" type="time" name="promo_from" value="{{ old('promo_from', $court->promo_from ? substr($court->promo_from, 0, 5) : '') }}"></label>
                    <label class="text-sm text-slate-700">Fin<input class="mt-1 w-full rounded-lg border-slate-300" type="time" name="promo_to" value="{{ old('promo_to', $court->promo_to ? substr($court->promo_to, 0, 5) : '') }}"></label>
                </div>
                @error('promo_percent')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
            </div>
            <div class="sm:col-span-2">
                <button class="rounded-lg bg-emerald-700 px-5 py-3 font-semibold text-white">Enregistrer le terrain</button>
            </div>
        </form>
    </div>
</x-app-layout>
