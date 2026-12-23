<footer class="border-t border-emerald-900 bg-gradient-to-b from-[#064e3b] to-emerald-950 text-white">
    <div class="mx-auto grid max-w-7xl gap-8 px-5 py-10 sm:px-10 md:grid-cols-[1fr_auto] md:items-center lg:px-12">
        <div>
            <p class="text-xl font-extrabold tracking-tight">Terrain TN</p>
            <p class="mt-2 max-w-lg text-sm leading-6 text-emerald-100">La plateforme tunisienne pour trouver un terrain, réserver et partager le plaisir du sport.</p>
        </div>
        <nav class="flex flex-wrap gap-x-6 gap-y-3 text-sm font-semibold text-emerald-100" aria-label="Liens de pied de page">
            <a href="{{ route('courts.index') }}" class="transition hover:text-white">Terrains</a>
            <a href="{{ route('login') }}" class="transition hover:text-white">Connexion</a>
            <a href="{{ route('register') }}" class="transition hover:text-white">Créer un compte</a>
        </nav>
        <p class="border-t border-white/15 pt-5 text-xs text-emerald-200 md:col-span-2">© Terrain TN 2026</p>
    </div>
</footer>
