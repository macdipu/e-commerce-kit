<section aria-labelledby="questions-heading">
    <div class="grid gap-8 lg:grid-cols-[1fr_2fr]">
        <div>
            <h2 id="questions-heading" class="shop-h3 text-[20px]!">{{ __('Ask a question') }}</h2>
            @if ($asked)
                <p class="mt-5 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ __('Thank you! We will answer soon. You can see the reply here and in your account.') }}</p>
            @endif
            @if ($signedIn)
                <form wire:submit="ask" class="mt-5 space-y-3">
                    <label for="q-text" class="block text-[14px] text-ink">{{ __('What would you like to know about this product?') }}</label>
                    <textarea id="q-text" wire:model="question" rows="4" maxlength="500" class="shop-input"></textarea>
                    @error('question')<p class="hs-error">{{ $message }}</p>@enderror
                    <button type="submit" class="h-11 rounded-full bg-accent px-6 text-[14px] font-semibold text-on-accent hover:brightness-95" wire:loading.attr="disabled" wire:target="ask">{{ __('Send question') }}</button>
                </form>
            @else
                <p class="mt-5 text-[14px] text-muted">{{ __('Sign in to ask the shop about this product. We will reply here.') }}</p>
                <a href="{{ $signInUrl }}" class="mt-3 inline-flex h-11 items-center rounded-full bg-accent px-6 text-[14px] font-semibold text-on-accent hover:brightness-95">{{ __('Sign in to ask') }}</a>
            @endif
        </div>

        <div>
            @if ($mine->isNotEmpty())
                <ul class="mb-6 space-y-3">
                    @foreach ($mine as $q)
                        <li class="rounded-xl border border-amber-200 bg-amber-50 p-4" wire:key="mine-{{ $q->id }}">
                            <p class="text-[14px] font-medium text-ink">{{ $q->question }}</p>
                            <p class="mt-1 text-[12px] text-amber-800">{{ __('Your question · waiting for the shop to reply') }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif

            @forelse ($questions as $q)
                <article class="border-b border-line py-4 first:pt-0" wire:key="q-{{ $q->id }}">
                    <p class="text-[15px] font-semibold text-ink"><span class="text-accent-ink">{{ __('Q') }}:</span> {{ $q->question }}</p>
                    <p class="mt-0.5 text-[12px] text-muted">{{ $q->askerName() }}@if ($q->source) · {{ $q->source->via() }}@endif · {{ $q->created_at->format('d M Y') }}</p>
                    <p class="mt-2 whitespace-pre-line rounded-xl bg-wash px-4 py-3 text-[14px] text-ink"><span class="font-semibold">{{ __('Shop') }}:</span> {{ $q->answer }}</p>
                </article>
            @empty
                <p class="text-[14px] text-muted">{{ __('No questions yet. Be the first to ask.') }}</p>
            @endforelse
            @if ($total > $questions->count())
                <button type="button" wire:click="more" class="mt-4 text-[14px] font-semibold text-accent-ink underline">{{ __('Show more questions') }}</button>
            @endif
        </div>
    </div>
</section>
