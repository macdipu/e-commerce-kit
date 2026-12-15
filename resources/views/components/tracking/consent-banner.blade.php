{{-- Shown only when "Ask visitors for tracking consent" is switched on. --}}
<div x-data="{ open: true }" x-show="open" x-cloak class="fixed inset-x-3 bottom-20 z-50 mx-auto max-w-xl rounded-2xl border border-stone-200 bg-white p-4 shadow-xl md:bottom-4" role="dialog" aria-labelledby="consent-title">
    <p id="consent-title" class="text-sm font-semibold text-stone-900">{{ __('Cookies & ads') }}</p>
    <p class="mt-1 text-sm text-stone-600">{{ __('We use cookies to measure our ads and improve the shop. Is that okay?') }}</p>
    <div class="mt-3 flex gap-2">
        <button type="button" class="hs-btn-primary px-4 py-2" x-on:click="document.cookie = 'hs_consent=granted; path=/; max-age=31536000; samesite=lax'; location.reload()">{{ __('Accept') }}</button>
        <button type="button" class="hs-btn-secondary px-4 py-2" x-on:click="document.cookie = 'hs_consent=denied; path=/; max-age=31536000; samesite=lax'; open = false">{{ __('No thanks') }}</button>
    </div>
</div>
