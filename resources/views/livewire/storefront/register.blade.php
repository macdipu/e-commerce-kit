<div>
    @if (! $open)
        <x-account.card :title="__('Create an account')" :subtitle="__('New accounts are not available right now.')">
            <a href="{{ route('account') }}" class="flex h-12 w-full items-center justify-center rounded-lg bg-accent font-semibold text-white">{{ __('Back to sign in') }}</a>
        </x-account.card>
    @elseif ($stage === 'form')
        <x-account.card :title="__('Create an account')" :subtitle="__('It takes one minute. We will text you a code to confirm your number.')">
            <form wire:submit="start" class="space-y-4">
                <x-account.field id="reg-name" :label="__('Your name')" icon="user" type="text" autocomplete="name" wire:model="name" :error="$errors->first('name')" />
                <x-account.field id="reg-phone" :label="__('Mobile number')" icon="mobile" type="tel" inputmode="tel" autocomplete="tel" wire:model="phone" placeholder="01XXXXXXXXX" :error="$errors->first('phone')" />
                <x-account.field id="reg-email" :label="__('Email (optional)')" icon="envelope" type="email" autocomplete="email" wire:model="email" :error="$errors->first('email')" />
                <x-account.field id="reg-password" :label="__('Password (at least 8 letters or numbers)')" icon="lock" :password="true" autocomplete="new-password" wire:model="password" :error="$errors->first('password')" />
                <x-account.button target="start">{{ __('Continue') }}</x-account.button>
            </form>
            @if ($googleOn)
                <div class="my-5 flex items-center gap-3 text-[13px] text-[#999]"><span class="h-px flex-1 bg-[#e5e5e5]"></span>{{ __('or') }}<span class="h-px flex-1 bg-[#e5e5e5]"></span></div>
                <x-account.google />
            @endif
            <p class="mt-6 text-center text-[14px] text-[#646464]">{{ __('Already have an account?') }} <a href="{{ route('account') }}" class="font-semibold text-accent">{{ __('Sign in') }}</a></p>
        </x-account.card>
    @else
        <x-account.card :title="__('Confirm your number')" :subtitle="__('We sent a 6-digit code to :phone.', ['phone' => $phone])" icon="chat">
            <form wire:submit="verify" class="space-y-4">
                @if ($demoCode)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ __('Demo mode — no SMS is sent. Your code is') }} <strong>{{ $demoCode }}</strong></p>@endif
                <div>
                    <label for="reg-code" class="sr-only">{{ __('Code') }}</label>
                    <input id="reg-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" wire:model="code" autofocus placeholder="••••••"
                           class="h-14 w-full rounded-lg border border-[#ddd] text-center font-mono text-[24px] tracking-[0.5em] text-[#232930] focus:border-accent focus:ring-2 focus:ring-accent/15 focus:outline-none">
                    @error('code')<p class="mt-1.5 text-[13px] text-red-600">{{ $message }}</p>@enderror
                </div>
                <x-account.button target="verify">{{ __('Create account') }}</x-account.button>
                <button type="button" wire:click="back" class="w-full text-[14px] text-[#646464] underline">{{ __('Go back') }}</button>
            </form>
        </x-account.card>
    @endif
</div>
