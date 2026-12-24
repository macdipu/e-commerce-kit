<div>
    @if (! $open)
        <x-account.card :title="__('Forgot password?')" :subtitle="__('Password reset is not available right now. Please contact the shop.')">
            <a href="{{ route('account') }}" class="flex h-12 w-full items-center justify-center rounded-full bg-accent font-semibold text-on-accent">{{ __('Back to sign in') }}</a>
        </x-account.card>
    @elseif ($stage === 'phone')
        <x-account.card :title="__('Forgot password?')" :subtitle="__('Enter your mobile number. We will text you a code to set a new password.')" icon="lock">
            <form wire:submit="sendCode" class="space-y-4">
                <x-account.field id="fp-phone" :label="__('Mobile number')" icon="mobile" type="tel" inputmode="tel" autocomplete="tel" wire:model="phone" placeholder="01XXXXXXXXX" :error="$errors->first('phone')" />
                <x-account.button target="sendCode">{{ __('Send code') }}</x-account.button>
            </form>
            <p class="mt-6 text-center text-[14px]"><a href="{{ route('account') }}" class="font-semibold text-accent-ink">{{ __('Back to sign in') }}</a></p>
        </x-account.card>
    @else
        <x-account.card :title="__('Choose a new password')" :subtitle="__('We sent a 6-digit code to :phone.', ['phone' => $phone])" icon="lock">
            <form wire:submit="saveNewPassword" class="space-y-4">
                @if ($demoCode)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ __('Demo mode — no SMS is sent. Your code is') }} <strong>{{ $demoCode }}</strong></p>@endif
                <x-account.field id="fp-code" :label="__('Code')" icon="chat" inputmode="numeric" autocomplete="one-time-code" maxlength="6" wire:model="code" :error="$errors->first('code')" />
                <x-account.field id="fp-password" :label="__('New password (at least 8 letters or numbers)')" icon="lock" :password="true" autocomplete="new-password" wire:model="password" :error="$errors->first('password')" />
                <x-account.button target="saveNewPassword">{{ __('Save and sign in') }}</x-account.button>
                <button type="button" wire:click="back" class="w-full text-[14px] text-muted underline">{{ __('Go back') }}</button>
            </form>
        </x-account.card>
    @endif
</div>
