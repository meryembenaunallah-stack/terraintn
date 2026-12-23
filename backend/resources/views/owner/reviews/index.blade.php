<x-app-layout>
    <div class="mx-auto max-w-5xl px-4 py-10 sm:px-6 lg:px-8">
        <p class="font-semibold text-emerald-700">Espace propriétaire</p>
        <h1 class="mt-1 text-3xl font-bold text-slate-900">Avis des joueurs</h1>

        <div class="mt-6 space-y-4">
            @forelse ($reviews as $review)
                <article class="rounded-2xl border border-slate-200 bg-white p-5">
                    <p class="font-bold text-slate-900">{{ $review->booking->court->club->name }} · {{ $review->booking->court->name }}</p>
                    <p class="mt-1 text-sm text-slate-600">{{ $review->booking->user?->name ?? 'Client' }} · {{ $review->rating }}/5 ★</p>
                    @if ($review->comment)
                        <p class="mt-3 text-slate-700">{{ $review->comment }}</p>
                    @endif
                    @if ($review->owner_reply)
                        <p class="mt-3 border-l-2 border-emerald-500 pl-3 text-sm text-slate-600"><strong>Votre réponse :</strong> {{ $review->owner_reply }}</p>
                    @else
                        <form class="mt-4 space-y-3" method="POST" action="{{ route('owner.reviews.reply', $review) }}">
                            @csrf
                            <label class="block text-sm font-medium text-slate-700">Répondre à cet avis
                                <textarea class="mt-1 block w-full rounded-lg border-slate-300" name="owner_reply" rows="3" maxlength="2000" required></textarea>
                            </label>
                            @error('owner_reply')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                            <button class="rounded-lg bg-emerald-700 px-4 py-2 font-semibold text-white">Publier la réponse</button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="rounded-xl bg-slate-100 p-6 text-slate-700">Aucun avis pour vos clubs.</p>
            @endforelse
        </div>
        <div class="mt-7">{{ $reviews->links() }}</div>
    </div>
</x-app-layout>
