{{-- Proof by SMS code to the account's own number (AccountSecurity::sendConfirmCode). --}}
<div class="space-y-2">
    <p class="text-[13px] text-muted">{{ __('To make sure it is you, we send a code to :phone.', ['phone' => $customer->phone]) }}</p>
    @if ($confirmSent)
        {!! $demo($demoCode) !!}
        <x-account.field id="sec-confirm-code" :label="__('Code')" icon="chat" inputmode="numeric" autocomplete="one-time-code" maxlength="6" wire:model="confirmCode" :error="$errors->first('confirmCode')" />
        <button type="button" wire:click="sendConfirmCode" class="text-[13px] font-semibold text-accent-ink">{{ __('Send again') }}</button>
    @else
        <button type="button" wire:click="sendConfirmCode" wire:loading.attr="disabled" wire:target="sendConfirmCode" class="inline-flex h-11 items-center rounded-lg border border-accent px-4 text-[14px] font-semibold text-accent-ink hover:bg-accent-50">{{ __('Send code') }}</button>
        @error('confirmCode')<p class="text-[13px] text-red-600">{{ $message }}</p>@enderror
    @endif
</div>
