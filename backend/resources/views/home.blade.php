<x-app-layout>
    @php
        $heroFiles = glob(public_path('images/hero/hero-*.jpg')) ?: [];
        natsort($heroFiles);
        $heroSlides = array_values(array_filter(array_map(function (string $file): ?array {
            $dimensions = getimagesize($file);
            if ($dimensions === false) {
                return null;
            }

            return [
                'src' => asset('images/hero/'.basename($file).'?v=20261209'),
                'name' => basename($file),
                'width' => $dimensions[0],
                'height' => $dimensions[1],
            ];
        }, $heroFiles)));

        if ($heroSlides === []) {
            $heroSlides = [null];
        }
    @endphp

    <section
        class="relative isolate min-h-[34rem] overflow-hidden bg-[#064e3b] bg-cover bg-center text-white sm:min-h-[38rem]"
        data-hero-carousel
        aria-label="Diaporama Terrain TN"
        style="background-image: linear-gradient(90deg, rgb(6 78 59 / 75%) 0%, rgb(6 78 59 / 30%) 55%, transparent 100%), url('{{ asset('images/hero/hero-placeholder.svg') }}')"
    >
        @foreach ($heroSlides as $index => $image)
            <div
                class="pointer-events-none absolute inset-0 transition-opacity duration-700 ease-in-out motion-reduce:transition-none"
                data-hero-slide
                aria-hidden="{{ $index === 0 ? 'false' : 'true' }}"
                style="opacity: {{ $index === 0 ? '1' : '0' }}"
            >
                @if ($image)
                    @if ($image['width'] < 1600)
                        <!-- {{ $image['name'] }} is {{ $image['width'] }}px wide, below 1600px. -->
                    @endif
                    <img
                        src="{{ $image['src'] }}"
                        alt=""
                        width="{{ $image['width'] }}"
                        height="{{ $image['height'] }}"
                        loading="{{ $index === 0 ? 'eager' : 'lazy' }}"
                        class="h-full min-h-[34rem] w-full object-cover object-center sm:min-h-[38rem]"
                    >
                    <div class="absolute inset-0 bg-gradient-to-r from-[#064e3b]/75 via-[#064e3b]/30 to-transparent"></div>
                @endif
            </div>
        @endforeach

        <div class="pointer-events-none absolute inset-x-0 bottom-0 z-10 h-[100px] sm:h-[160px]" style="background: linear-gradient(to bottom, transparent 0%, #ecfdf5 100%)"></div>

        <div class="relative z-20 mx-auto flex min-h-[34rem] max-w-6xl flex-col justify-center px-5 pb-24 pt-16 sm:min-h-[38rem] sm:px-10 lg:px-12">
            <p class="font-semibold uppercase tracking-[0.2em] text-[#34d399]">SPORT · RÉSERVATION · PARTAGE</p>
            <h1 class="mt-4 text-5xl font-black leading-tight sm:text-7xl">Terrain TN</h1>
            <p class="mt-5 max-w-2xl text-lg text-emerald-50">Trouvez votre terrain, réunissez votre équipe et jouez partout en Tunisie.</p>
            <a href="{{ route('courts.index') }}" class="mt-8 inline-flex w-fit items-center gap-3 rounded-xl bg-gradient-to-r from-[#34d399] to-[#047857] px-7 py-4 text-base font-bold text-[#064e3b] shadow-lg shadow-emerald-950/25 transition hover:-translate-y-0.5 hover:shadow-xl focus:outline-none focus:ring-4 focus:ring-emerald-200/60">
                Trouver un terrain <span aria-hidden="true">→</span>
            </a>
        </div>

        <div class="absolute bottom-[130px] left-5 right-5 z-30 flex items-center justify-between sm:bottom-[190px] sm:left-10 sm:right-10 lg:left-12 lg:right-12">
            <button type="button" class="rounded-full border border-white/50 bg-black/20 px-4 py-2 text-sm font-semibold text-white transition hover:bg-white/20" data-hero-previous aria-label="Diapositive précédente">←</button>
            <div class="flex items-center gap-2" aria-label="Choisir une diapositive">
                @foreach ($heroSlides as $index => $image)
                    <button
                        type="button"
                        class="h-2.5 w-2.5 rounded-full transition {{ $index === 0 ? 'bg-white' : 'bg-white/50' }}"
                        data-hero-dot="{{ $index }}"
                        aria-label="Diapositive {{ $index + 1 }}"
                        aria-current="{{ $index === 0 ? 'true' : 'false' }}"
                    ></button>
                @endforeach
            </div>
            <button type="button" class="rounded-full border border-white/50 bg-black/20 px-4 py-2 text-sm font-semibold text-white transition hover:bg-white/20" data-hero-next aria-label="Diapositive suivante">→</button>
        </div>
    </section>

    <div class="bg-gradient-to-b from-[#ecfdf5] via-[#d1fae5] to-[#064e3b]">
        <section class="relative z-10 mx-auto -mt-10 max-w-6xl px-5 pb-16 pt-0 sm:px-10 sm:pb-24 lg:px-12" aria-labelledby="how-it-works">
            <div class="home-reveal mx-auto max-w-2xl text-center" data-home-reveal>
                <p class="text-sm font-bold uppercase tracking-[0.18em] text-[#047857]">Le sport, simplement</p>
                <h2 id="how-it-works" class="mt-3 text-3xl font-black text-[#064e3b] sm:text-4xl">Du terrain au match, en quelques étapes</h2>
                <p class="mt-4 text-base leading-7 text-slate-700">Tout ce qu’il faut pour organiser votre prochaine partie, simplement.</p>
            </div>

            <div class="mt-10 grid gap-5 md:grid-cols-3">
                <article class="home-reveal rounded-2xl border border-white/70 bg-white/80 p-6 shadow-lg shadow-emerald-900/5 backdrop-blur-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl sm:p-8" data-home-reveal>
                    <span class="grid h-14 w-14 place-items-center rounded-2xl bg-emerald-100 text-[#047857]" aria-hidden="true">
                        <svg viewBox="0 0 24 24" class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="1.8">
                            <circle cx="10.8" cy="10.8" r="6.8"></circle>
                            <path stroke-linecap="round" d="m16 16 5 5"></path>
                        </svg>
                    </span>
                    <h3 class="mt-5 text-xl font-black text-[#064e3b]">Cherchez</h3>
                    <p class="mt-2 leading-7 text-slate-700">Filtrez les terrains par sport, club, ville et prix.</p>
                </article>
                <article class="home-reveal rounded-2xl border border-white/70 bg-white/80 p-6 shadow-lg shadow-emerald-900/5 backdrop-blur-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl sm:p-8" data-home-reveal>
                    <span class="grid h-14 w-14 place-items-center rounded-2xl bg-emerald-100 text-[#047857]" aria-hidden="true">
                        <svg viewBox="0 0 24 24" class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3.5" y="5" width="17" height="16" rx="2"></rect>
                            <path d="M7.5 3v4M16.5 3v4M3.5 9.5h17"></path>
                            <path d="m8.5 14 2 2 5-5"></path>
                        </svg>
                    </span>
                    <h3 class="mt-5 text-xl font-black text-[#064e3b]">Réservez</h3>
                    <p class="mt-2 leading-7 text-slate-700">Choisissez un créneau libre et réservez en quelques clics.</p>
                </article>
                <article class="home-reveal rounded-2xl border border-white/70 bg-white/80 p-6 shadow-lg shadow-emerald-900/5 backdrop-blur-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl sm:p-8" data-home-reveal>
                    <span class="grid h-14 w-14 place-items-center rounded-2xl bg-emerald-100 text-[#047857]" aria-hidden="true">
                        <svg viewBox="0 0 24 24" class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9"></circle>
                            <path d="m12 7 3 2-1 3h-4l-1-3 3-2ZM9 12l-2.5 2 1 3M15 12l2.5 2-1 3M9 9l-3.5-1M15 9l3.5-1M11 15l1 3"></path>
                        </svg>
                    </span>
                    <h3 class="mt-5 text-xl font-black text-[#064e3b]">Jouez</h3>
                    <p class="mt-2 leading-7 text-slate-700">Venez avec votre équipe ou trouvez des joueurs pour compléter le match.</p>
                </article>
            </div>

            <div class="home-reveal mt-10 grid overflow-hidden rounded-2xl bg-[#064e3b] text-white shadow-xl shadow-emerald-950/15 sm:grid-cols-2 lg:grid-cols-4" data-home-reveal>
                <div class="px-5 py-6 text-center sm:px-6"><strong class="block text-2xl font-black">5 villes</strong></div>
                <div class="border-t border-white/15 px-5 py-6 text-center sm:border-l sm:px-6"><strong class="block text-2xl font-black">4 sports</strong></div>
                <div class="border-t border-white/15 px-5 py-6 text-center sm:border-l sm:px-6"><strong class="block text-lg font-black">Réservation en ligne</strong></div>
                <div class="border-t border-white/15 px-5 py-6 text-center sm:border-l sm:px-6"><strong class="block text-lg font-black">Matchs ouverts</strong></div>
            </div>

            @if ($popularClubs->isNotEmpty())
                <section class="home-reveal mt-16" data-home-reveal aria-labelledby="popular-clubs">
                    <p class="text-sm font-bold uppercase tracking-[0.18em] text-[#047857]">Les plus réservés</p>
                    <h2 id="popular-clubs" class="mt-2 text-3xl font-black text-[#064e3b]">Clubs populaires</h2>
                    <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($popularClubs as $club)
                            <article class="rounded-2xl border border-white/70 bg-white/90 p-5 shadow-lg shadow-emerald-900/5">
                                <h3 class="text-lg font-bold text-[#064e3b]">{{ $club->name }}</h3>
                                <p class="mt-1 text-sm text-slate-600">{{ $club->city->name }} · {{ $club->bookings_count }} réservation(s)</p>
                                <a href="{{ route('courts.index', ['club' => $club->id]) }}" class="mt-4 inline-flex font-semibold text-[#047857]">Voir les terrains →</a>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($newClubs->isNotEmpty())
                <section class="home-reveal mt-10" data-home-reveal aria-labelledby="new-clubs">
                    <p class="text-sm font-bold uppercase tracking-[0.18em] text-[#047857]">À découvrir</p>
                    <h2 id="new-clubs" class="mt-2 text-3xl font-black text-[#064e3b]">Nouveaux clubs</h2>
                    <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($newClubs as $club)
                            <article class="rounded-2xl border border-white/70 bg-white/90 p-5 shadow-lg shadow-emerald-900/5">
                                <h3 class="text-lg font-bold text-[#064e3b]">{{ $club->name }}</h3>
                                <p class="mt-1 text-sm text-slate-600">{{ $club->city->name }}</p>
                                <a href="{{ route('courts.index', ['club' => $club->id]) }}" class="mt-4 inline-flex font-semibold text-[#047857]">Voir les terrains →</a>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="home-reveal mt-16 rounded-3xl bg-gradient-to-r from-[#047857] to-[#064e3b] px-6 py-10 text-center text-white shadow-xl shadow-emerald-950/15 sm:mt-24 sm:px-12 sm:py-14" data-home-reveal aria-labelledby="ready-to-play">
                <p class="text-sm font-bold uppercase tracking-[0.18em] text-emerald-100">Votre prochain match commence ici</p>
                <h2 id="ready-to-play" class="mt-3 text-3xl font-black sm:text-4xl">Prêt à jouer&nbsp;?</h2>
                <div class="mt-7 flex flex-col justify-center gap-3 sm:flex-row">
                    <a href="{{ route('courts.index') }}" class="rounded-xl bg-white px-6 py-3.5 font-bold text-[#064e3b] shadow-md transition hover:-translate-y-0.5 hover:bg-emerald-50">Trouver un terrain</a>
                    <a href="{{ route('register') }}" class="rounded-xl border border-white/70 bg-white/10 px-6 py-3.5 font-bold text-white transition hover:-translate-y-0.5 hover:bg-white/20">Créer un compte</a>
                </div>
            </section>
        </section>
    </div>

    <style>
        .home-motion-enabled .home-reveal {
            opacity: 0;
            transform: translateY(14px);
            transition: opacity 600ms ease, transform 600ms ease;
        }

        .home-motion-enabled .home-reveal.is-visible {
            opacity: 1;
            transform: translateY(0);
        }

        @media (prefers-reduced-motion: reduce) {
            .home-reveal,
            .home-reveal.is-visible {
                opacity: 1;
                transform: none;
                transition: none;
            }
        }
    </style>

    <script>
        (() => {
            const carousel = document.querySelector('[data-hero-carousel]');
            if (!carousel) return;

            const slides = [...carousel.querySelectorAll('[data-hero-slide]')];
            const dots = [...carousel.querySelectorAll('[data-hero-dot]')];
            let current = 0;
            let timer;
            let isHovered = false;

            const show = (index) => {
                current = (index + slides.length) % slides.length;
                slides.forEach((slide, position) => {
                    const active = position === current;
                    slide.style.opacity = active ? '1' : '0';
                    slide.setAttribute('aria-hidden', active ? 'false' : 'true');
                });
                dots.forEach((dot, position) => {
                    dot.classList.toggle('bg-white', position === current);
                    dot.classList.toggle('bg-white/50', position !== current);
                    dot.setAttribute('aria-current', position === current ? 'true' : 'false');
                });
            };
            const stop = () => window.clearInterval(timer);
            const start = () => {
                stop();
                if (isHovered) return;
                timer = window.setInterval(() => show(current + 1), 5000);
            };

            carousel.querySelector('[data-hero-previous]').addEventListener('click', () => { show(current - 1); start(); });
            carousel.querySelector('[data-hero-next]').addEventListener('click', () => { show(current + 1); start(); });
            dots.forEach((dot) => dot.addEventListener('click', () => { show(Number(dot.dataset.heroDot)); start(); }));
            carousel.addEventListener('mouseenter', () => {
                isHovered = true;
                stop();
            });
            carousel.addEventListener('mouseleave', () => {
                isHovered = false;
                start();
            });
            start();

            const revealItems = [...document.querySelectorAll('[data-home-reveal]')];
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !('IntersectionObserver' in window)) {
                return;
            }

            document.documentElement.classList.add('home-motion-enabled');
            const observer = new IntersectionObserver((entries, currentObserver) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible');
                        currentObserver.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.12 });
            revealItems.forEach((item) => observer.observe(item));
        })();
    </script>

    <x-footer />
</x-app-layout>
