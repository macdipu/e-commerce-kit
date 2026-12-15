{{-- SMS code step shown when the fraud check asks for phone verification. --}}
<div class="mt-5 rounded-2xl border-2 border-brand-200 bg-brand-50 p-4" role="region" aria-labelledby="otp-title">
    <p id="otp-title" class="font-semibold text-stone-900">{{ __('Verify your mobile number') }}</p>
    <p class="mt-1 text-sm text-stone-600">{{ $otpMessage ?? __('We need to confirm this number before placing the order.') }}</p>
    @if ($otpDemoCode)
        <p class="mt-2 rounded-lg bg-amber-100 px-3 py-2 text-sm text-amber-900">Demo mode — no real SMS is sent. Your code is <strong class="font-mono tracking-widest">{{ $otpDemoCode }}</strong></p>
    @endif
    <div class="mt-3 flex gap-2">
        <label for="otpCode" class="sr-only">{{ __('6-digit code') }}</label>
        <input id="otpCode" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" wire:model="otpCode" wire:keydown.enter.prevent="verifyOtp"
               placeholder="••••••" class="hs-input py-3 text-center font-mono text-xl tracking-[0.5em]" @error('otpCode') aria-invalid="true" @enderror>
        <button type="button" wire:click="verifyOtp" wire:loading.attr="disabled" wire:target="verifyOtp" class="hs-btn-primary px-5">{{ __('Verify & order') }}</button>
    </div>
    @error('otpCode')<p class="hs-error">{{ $message }}</p>@enderror
    <button type="button" wire:click="sendOtp" class="mt-2 text-sm font-medium text-brand-700 underline">{{ __('Send a new code') }}</button>
</div>
