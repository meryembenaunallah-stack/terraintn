<article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <div class="flex items-start justify-between gap-3">
        <div>
            <p class="text-sm font-semibold text-emerald-700">{{ $court->sport->name }}</p>
            <h3 class="mt-1 text-lg font-bold text-slate-900">
                <a href="{{ route('courts.show', $court) }}" class="hover:text-emerald-700">{{ $court->name }}</a>
            </h3>
            <p class="text-sm text-slate-600">{{ $court->club->name }} · {{ $court->club->city->name }}</p>
        </div>
        @if ($court->promo_percent)
            <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-900">−{{ $court->promo_percent }} %</span>
        @endif
    </div>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-2 text-sm text-slate-700">
        <span>{{ $court->surface }}</span>
        @php
            $slotPrice = (float) $court->price_per_hour * ((int) $court->slot_duration / 60);
        @endphp
        <span>{{ number_format($slotPrice, 3, ',', ' ') }} TND / créneau</span>
    </div>
    @if (isset($court->average_rating) && $court->average_rating !== null)
        <p class="mt-2 text-sm font-semibold text-amber-700">{{ number_format((float) $court->average_rating, 1, ',', ' ') }}/5 ★</p>
    @endif
    <a href="{{ route('courts.show', $court) }}" class="mt-4 inline-flex font-semibold text-emerald-700 hover:text-emerald-900">Voir le terrain <span aria-hidden="true">&rarr;</span></a>
</article>
