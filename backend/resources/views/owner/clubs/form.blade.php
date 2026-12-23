<x-app-layout>
    <div class="mx-auto max-w-2xl px-4 py-10 sm:px-6">
        <a href="{{ route('owner.clubs.index') }}" class="font-semibold text-emerald-700">&larr; Mes clubs</a>
        <h1 class="mt-3 text-3xl font-bold text-slate-900">{{ $club->exists ? 'Modifier le club' : 'Créer un club' }}</h1>
        <form class="mt-6 space-y-5 rounded-2xl border border-slate-200 bg-white p-6" method="POST" action="{{ $club->exists ? route('owner.clubs.update', $club) : route('owner.clubs.store') }}">
            @csrf
            @if ($club->exists) @method('PUT') @endif
            <label class="block text-sm font-medium text-slate-700">Nom
                <input class="mt-1 w-full rounded-lg border-slate-300" name="name" maxlength="120" value="{{ old('name', $club->name) }}" required>
                @error('name')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
            </label>
            <label class="block text-sm font-medium text-slate-700">Ville
                <select class="mt-1 w-full rounded-lg border-slate-300" name="city_id" required>
                    <option value="">Choisir une ville</option>
                    @foreach ($cities as $city)<option value="{{ $city->id }}" @selected(old('city_id', $club->city_id) == $city->id)>{{ $city->name }}</option>@endforeach
                </select>
                @error('city_id')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
            </label>
            <label class="block text-sm font-medium text-slate-700">Adresse
                <input class="mt-1 w-full rounded-lg border-slate-300" name="address" maxlength="255" value="{{ old('address', $club->address) }}" required>
                @error('address')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
            </label>
            <label class="block text-sm font-medium text-slate-700">Téléphone (8 chiffres, facultatif)
                <input class="mt-1 w-full rounded-lg border-slate-300" name="phone" type="tel" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" value="{{ old('phone', $club->phone) }}">
                @error('phone')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
            </label>
            <label class="block text-sm font-medium text-slate-700">Description
                <textarea class="mt-1 w-full rounded-lg border-slate-300" name="description" rows="4" maxlength="5000">{{ old('description', $club->description) }}</textarea>
                @error('description')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
            </label>
            <button class="rounded-lg bg-emerald-700 px-5 py-3 font-semibold text-white">Enregistrer le club</button>
        </form>
    </div>
</x-app-layout>
