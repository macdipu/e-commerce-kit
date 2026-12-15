<div>
    @if ($enabled)
        <section class="mx-auto max-w-7xl px-4 pt-10 sm:px-6" aria-labelledby="assistant-heading">
            <div class="rounded-3xl border border-brand-100 bg-brand-50/60 p-5 sm:p-8">
                <h2 id="assistant-heading" class="text-xl font-bold text-stone-900">{{ __('Not sure what to buy? Ask us') }}</h2>
                <p class="mt-1 text-sm text-stone-600">{{ __('Tell us what you need, for example "something healthy for breakfast" or "a gift for my mother".') }}</p>
                <form wire:submit="ask" class="mt-4 flex flex-col gap-2 sm:flex-row">
                    <label for="assistant-q" class="sr-only">{{ __('Your question') }}</label>
                    <input id="assistant-q" type="text" wire:model="question" maxlength="300" class="hs-input flex-1" placeholder="{{ __('What are you looking for?') }}">
                    <button type="submit" class="hs-btn-primary px-6" wire:loading.attr="disabled" wire:target="ask">
                        <span wire:loading.remove wire:target="ask">{{ __('Ask') }}</span>
                        <span wire:loading wire:target="ask">{{ __('Thinking…') }}</span>
                    </button>
                </form>
                @error('question')<p class="hs-error">{{ $message }}</p>@enderror

                @if ($asked)
                    <div class="mt-5" role="status" aria-live="polite">
                        @if ($message !== '')<p class="text-stone-800">{{ $message }}</p>@endif
                        @if ($products->isNotEmpty())
                            <div class="mt-4 grid grid-cols-2 gap-3 sm:gap-5 lg:grid-cols-4">
                                @foreach ($products as $product)
                                    <div wire:key="as-{{ $product->id }}" class="flex flex-col gap-2">
                                        <x-product-card :product="$product" />
                                        @if (! empty($reasons[$product->id]))<p class="px-1 text-xs leading-snug text-stone-600">{{ $reasons[$product->id] }}</p>@endif
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="mt-2 text-sm text-stone-600">{{ __('We could not find a good match. Please call us and we will help you choose.') }}</p>
                        @endif
                        <p class="mt-3 text-xs text-stone-500">{{ __('Suggestions are made automatically and may not be perfect.') }}</p>
                        @if ($whatsappUrl)
                            <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="mt-3 inline-flex items-center gap-2 rounded-full bg-[#25d366] px-4 py-2 text-sm font-semibold text-white hover:opacity-90"><x-admin.whatsapp-icon class="size-4" /> {{ __('Ask us on WhatsApp') }}</a>
                        @endif
                    </div>
                @endif
            </div>
        </section>
    @endif
</div>
