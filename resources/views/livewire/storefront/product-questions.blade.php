<section class="rounded-md bg-white p-5 shadow-[0_2px_4px_rgba(0,0,0,.08)] sm:p-6" aria-labelledby="questions-heading">
    <div class="grid gap-8 lg:grid-cols-[1fr_2fr]">
        <div>
            <h2 id="questions-heading" class="relative inline-block pb-2 text-[20px] font-bold text-[#232930] after:absolute after:bottom-0 after:left-0 after:h-[3px] after:w-[60px] after:bg-accent">{{ __('Ask a question') }}</h2>
            @if ($asked)
                <p class="mt-5 rounded-md bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ __('Thank you! We will answer soon. You can see the reply here and in your account.') }}</p>
            @endif
            @if ($signedIn)
                <form wire:submit="ask" class="mt-5 space-y-3">
                    <label for="q-text" class="block text-[14px] text-[#232930]">{{ __('What would you like to know about this product?') }}</label>
                    <textarea id="q-text" wire:model="question" rows="4" maxlength="500" class="w-full rounded-[4px] border border-stone-300 px-4 py-3 text-[14px] focus:border-accent focus:outline-none"></textarea>
                    @error('question')<p class="hs-error">{{ $message }}</p>@enderror
                    <button type="submit" class="h-11 rounded-md bg-accent px-6 text-[14px] font-semibold text-white hover:bg-accent-700" wire:loading.attr="disabled" wire:target="ask">{{ __('Send question') }}</button>
                </form>
            @else
                <p class="mt-5 text-[14px] text-[#646464]">{{ __('Sign in to ask the shop about this product. We will reply here.') }}</p>
                <a href="{{ $signInUrl }}" class="mt-3 inline-flex h-11 items-center rounded-md bg-accent px-6 text-[14px] font-semibold text-white hover:bg-accent-700">{{ __('Sign in to ask') }}</a>
            @endif
        </div>

        <div>
            @if ($mine->isNotEmpty())
                <ul class="mb-6 space-y-3">
                    @foreach ($mine as $q)
                        <li class="rounded-md border border-amber-200 bg-amber-50 p-4" wire:key="mine-{{ $q->id }}">
                            <p class="text-[14px] font-medium text-[#232930]">{{ $q->question }}</p>
                            <p class="mt-1 text-[12px] text-amber-800">{{ __('Your question · waiting for the shop to reply') }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif

            @forelse ($questions as $q)
                <article class="border-b border-stone-100 py-4 first:pt-0" wire:key="q-{{ $q->id }}">
                    <p class="text-[15px] font-semibold text-[#232930]"><span class="text-accent">{{ __('Q') }}:</span> {{ $q->question }}</p>
                    <p class="mt-0.5 text-[12px] text-[#888]">{{ $q->askerName() }}@if ($q->source) · {{ $q->source->via() }}@endif · {{ $q->created_at->format('d M Y') }}</p>
                    <p class="mt-2 whitespace-pre-line rounded-md bg-stone-50 px-4 py-3 text-[14px] text-[#232930]"><span class="font-semibold">{{ __('Shop') }}:</span> {{ $q->answer }}</p>
                </article>
            @empty
                <p class="text-[14px] text-[#646464]">{{ __('No questions yet. Be the first to ask.') }}</p>
            @endforelse
            @if ($total > $questions->count())
                <button type="button" wire:click="more" class="mt-4 text-[14px] font-semibold text-accent underline">{{ __('Show more questions') }}</button>
            @endif
        </div>
    </div>
</section>
