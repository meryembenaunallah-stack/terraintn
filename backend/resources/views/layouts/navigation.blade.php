<nav class="border-b border-emerald-900/40 bg-gradient-to-r from-[#064e3b] via-[#047857] to-[#064e3b] text-white shadow-md shadow-emerald-950/10">
    <div x-data="{ open: false }" class="relative mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
        <a href="{{ route('home') }}" class="flex items-center gap-3 text-xl font-extrabold tracking-tight text-white">
            <span class="grid h-11 w-11 place-items-center rounded-full bg-white/95 p-1 shadow-md">
                <img src="{{ asset('terrain-tn-logo.png') }}" alt="" class="h-full w-full object-contain">
            </span>
            <span>Terrain TN</span>
        </a>
        <button
            type="button"
            class="inline-flex items-center justify-center rounded-lg border border-white/30 p-2 text-white transition hover:bg-white/10 md:hidden"
            :aria-expanded="open"
            :aria-label="open ? 'Fermer le menu' : 'Ouvrir le menu'"
            aria-controls="main-navigation"
            @click="open = !open"
        >
            <svg x-show="!open" aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"></path>
            </svg>
            <svg x-show="open" aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" d="m6 6 12 12M18 6 6 18"></path>
            </svg>
        </button>
        <div
            id="main-navigation"
            :class="open ? 'flex' : 'hidden'"
            class="absolute left-0 right-0 top-full z-50 flex-col gap-2 border-t border-white/10 bg-[#047857] px-4 py-3 text-sm font-medium text-emerald-50 shadow-lg md:static md:z-auto md:flex md:flex-row md:flex-wrap md:items-center md:gap-2 md:border-0 md:bg-transparent md:p-0 md:shadow-none"
            @click="open = false"
        >
            <a href="{{ route('courts.index') }}" class="rounded-lg px-3 py-2 transition hover:bg-white/10 hover:text-white">Terrains</a>
            @auth
                @if (auth()->user()->isPlayer())
                    <a href="{{ route('bookings.index') }}" class="rounded-lg px-3 py-2 transition hover:bg-white/10 hover:text-white">Mes réservations</a>
                    <a href="{{ route('matches.index') }}" class="rounded-lg px-3 py-2 transition hover:bg-white/10 hover:text-white">Matchs</a>
                    <a href="{{ route('matches.invitations') }}" class="rounded-lg px-3 py-2 transition hover:bg-white/10 hover:text-white">Invitations</a>
                    <a href="{{ route('favorites.index') }}" class="rounded-lg px-3 py-2 transition hover:bg-white/10 hover:text-white">Favoris</a>
                @else
                    <a href="{{ route('owner.clubs.index') }}" class="rounded-lg px-3 py-2 transition hover:bg-white/10 hover:text-white">Mes clubs</a>
                    <a href="{{ route('owner.bookings.index') }}" class="rounded-lg px-3 py-2 transition hover:bg-white/10 hover:text-white">Réservations reçues</a>
                    <a href="{{ route('owner.reviews.index') }}" class="rounded-lg px-3 py-2 transition hover:bg-white/10 hover:text-white">Avis</a>
                @endif
                <a href="{{ route('profile.edit') }}" class="rounded-lg px-3 py-2 transition hover:bg-white/10 hover:text-white">Profil</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="rounded-lg px-3 py-2 transition hover:bg-white/10 hover:text-white" type="submit">Déconnexion</button>
                </form>
            @else
                <a href="{{ route('login') }}" class="rounded-lg px-3 py-2 transition hover:bg-white/10 hover:text-white">Connexion</a>
                <a href="{{ route('register') }}" class="rounded-lg bg-white px-4 py-2 font-bold text-[#064e3b] shadow-sm transition hover:-translate-y-0.5 hover:bg-emerald-50">Créer un compte</a>
            @endauth
        </div>
    </div>
</nav>
