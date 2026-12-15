{{-- "Sign-in & security" on My account (App\Livewire\Storefront\AccountSecurity). --}}
@php
    $row = 'flex flex-wrap items-center justify-between gap-3 px-5 py-4';
    $link = 'text-[14px] font-semibold text-accent underline-offset-2 hover:underline';
    $panel = 'space-y-3 border-t border-stone-100 bg-[#fcfbf8] px-5 py-4';
    $demo = fn ($code) => $code ? '<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">'.e(__('Demo mode — no SMS is sent. Your code is')).' <strong>'.e($code).'</strong></p>' : '';
@endphp
<div x-data="{ msg: '' }" @account-saved.window="msg = $event.detail.message; setTimeout(() => msg = '', 5000)">
    @if ($customer)
        <h2 class="mt-8 text-[20px] font-bold text-[#232930]">{{ __('Sign-in & security') }}</h2>
        <p x-show="msg" x-cloak x-text="msg" role="status" class="mt-3 rounded-lg bg-emerald-50 px-4 py-2.5 text-[14px] text-emerald-800"></p>

        <div class="mt-4 divide-y divide-stone-100 overflow-hidden rounded-2xl bg-white shadow-[0_1px_4px_rgba(0,0,0,.05)]">
            {{-- Name and email --}}
            <div>
                <div class="{{ $row }}">
                    <div class="min-w-0">
                        <p class="text-[13px] text-[#888]">{{ __('Name and email') }}</p>
                        <p class="truncate font-semibold text-[#232930]">{{ $customer->name ?: __('No name yet') }}<span class="font-normal text-[#646464]">{{ $customer->email ? ' · '.$customer->email : '' }}</span></p>
                    </div>
                    <button type="button" wire:click="show('details')" class="{{ $link }}">{{ $open === 'details' ? __('Cancel') : __('Edit') }}</button>
                </div>
                @if ($open === 'details')
                    <form wire:submit="saveDetails" class="{{ $panel }}">
                        <x-account.field id="sec-name" :label="__('Your name')" icon="user" type="text" autocomplete="name" wire:model="name" :error="$errors->first('name')" />
                        <x-account.field id="sec-email" :label="__('Email (optional)')" icon="envelope" type="email" autocomplete="email" wire:model="email" :error="$errors->first('email')" />
                        <x-account.button target="saveDetails">{{ __('Save') }}</x-account.button>
                    </form>
                @endif
            </div>

            {{-- Mobile number (a Google account without one adds it in the box above) --}}
            @if ($customer->phone)
                <div>
                    <div class="{{ $row }}">
                        <div>
                            <p class="text-[13px] text-[#888]">{{ __('Mobile number') }}</p>
                            <p class="font-semibold text-[#232930]">{{ $customer->phone }}</p>
                        </div>
                        @if ($customer->is_blocked)
                            <span class="text-[13px] text-[#888]">{{ __('Contact the shop to change it') }}</span>
                        @elseif ($smsReady)
                            <button type="button" wire:click="show('number')" class="{{ $link }}">{{ $open === 'number' ? __('Cancel') : __('Change') }}</button>
                        @else
                            <span class="text-[13px] text-[#888]">{{ __('Ask the shop to change it') }}</span>
                        @endif
                    </div>
                    @if ($open === 'number')
                        <div class="{{ $panel }}">
                            <p class="text-[13px] text-[#646464]">{{ __('Your orders stay in your account. We send a code to the new number to make sure it is yours.') }}</p>
                            @if ($numberStage === 'phone')
                                <form wire:submit="sendNumberCode" class="space-y-3">
                                    <x-account.field id="sec-phone" :label="__('New mobile number')" icon="mobile" type="tel" inputmode="tel" autocomplete="tel" wire:model="newPhone" placeholder="01XXXXXXXXX" :error="$errors->first('newPhone')" />
                                    <x-account.button target="sendNumberCode">{{ __('Send code') }}</x-account.button>
                                </form>
                            @else
                                <form wire:submit="confirmNumber" class="space-y-3">
                                    {!! $demo($demoCode) !!}
                                    <x-account.field id="sec-phone-code" :label="__('Code we sent to :phone', ['phone' => $newPhone])" icon="lock" inputmode="numeric" autocomplete="one-time-code" maxlength="6" wire:model="numberCode" :error="$errors->first('numberCode')" />
                                    <x-account.button target="confirmNumber">{{ __('Change number') }}</x-account.button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>
            @endif

            {{-- Password --}}
            @if ($passwordOn && ($customer->password || ($customer->phone && $smsReady)))
                <div>
                    <div class="{{ $row }}">
                        <div>
                            <p class="text-[13px] text-[#888]">{{ __('Password') }}</p>
                            <p class="font-semibold text-[#232930]">{{ $customer->password ? '••••••••' : __('Not set: you sign in with a code') }}</p>
                        </div>
                        <button type="button" wire:click="show('password')" class="{{ $link }}">{{ $open === 'password' ? __('Cancel') : ($customer->password ? __('Change') : __('Set a password')) }}</button>
                    </div>
                    @if ($open === 'password')
                        <form wire:submit="savePassword" class="{{ $panel }}">
                            @if ($customer->password)
                                <x-account.field id="sec-current" :label="__('Current password')" icon="lock" :password="true" autocomplete="current-password" wire:model="currentPassword" :error="$errors->first('currentPassword')" />
                                <p class="text-[13px]"><a href="{{ route('account.forgot') }}" class="text-accent underline">{{ __('Forgot your current password?') }}</a></p>
                            @else
                                @include('livewire.storefront.partials.account-confirm-code', ['demo' => $demo])
                            @endif
                            <x-account.field id="sec-new" :label="__('New password (at least 8 letters or numbers)')" icon="lock" :password="true" autocomplete="new-password" wire:model="newPassword" :error="$errors->first('newPassword')" />
                            <x-account.button target="savePassword">{{ __('Save password') }}</x-account.button>
                        </form>
                    @endif
                </div>
            @endif

            {{-- Google --}}
            @if ($customer->google_id)
                <div class="{{ $row }}">
                    <div>
                        <p class="text-[13px] text-[#888]">{{ __('Google') }}</p>
                        <p class="font-semibold text-[#232930]">{{ __('Connected') }}</p>
                        @error('google')<p class="mt-1 text-[13px] text-red-600">{{ $message }}</p>@enderror
                    </div>
                    @if ($otherWayIn)
                        <button type="button" wire:click="disconnectGoogle" wire:confirm="{{ __('Disconnect Google? You will sign in with your mobile number instead.') }}" class="{{ $link }}">{{ __('Disconnect') }}</button>
                    @else
                        <span class="max-w-[220px] text-right text-[13px] text-[#888]">{{ __('Google is your only way in. Add your mobile number to keep access if you lose it.') }}</span>
                    @endif
                </div>
            @endif

            {{-- Other devices --}}
            <div class="{{ $row }}">
                <div>
                    <p class="text-[13px] text-[#888]">{{ __('Other devices') }}</p>
                    <p class="text-[14px] text-[#444]">{{ __('Lost a phone, or signed in on someone else\'s? Sign out everywhere else.') }}</p>
                </div>
                <button type="button" wire:click="signOutOthers" wire:confirm="{{ __('Sign out on every other device?') }}" class="{{ $link }}">{{ __('Sign out others') }}</button>
            </div>

            {{-- Close account --}}
            <div>
                <div class="{{ $row }}">
                    <div>
                        <p class="text-[13px] text-[#888]">{{ __('Close account') }}</p>
                        <p class="text-[14px] text-[#444]">{{ __('Removes your details, addresses and wishlist.') }}</p>
                    </div>
                    <button type="button" wire:click="show('close')" class="text-[14px] font-semibold text-red-600 underline-offset-2 hover:underline">{{ $open === 'close' ? __('Cancel') : __('Close account') }}</button>
                </div>
                @if ($open === 'close')
                    <form wire:submit="closeAccount" class="{{ $panel }}">
                        <p class="text-[13px] text-[#646464]">{{ __('The shop keeps your past orders (for deliveries, returns and its accounts). You can make a new account later with the same number.') }}</p>
                        @if ($customer->password)
                            <x-account.field id="sec-close-pw" :label="__('Your password')" icon="lock" :password="true" autocomplete="current-password" wire:model="currentPassword" :error="$errors->first('currentPassword')" />
                        @elseif ($customer->phone && $smsReady)
                            @include('livewire.storefront.partials.account-confirm-code', ['demo' => $demo])
                        @else
                            <x-account.field id="sec-close-word" :label="__('Type CLOSE to confirm')" icon="lock" type="text" autocomplete="off" wire:model="closeWord" :error="$errors->first('closeWord')" />
                        @endif
                        <button type="submit" class="inline-flex h-12 w-full items-center justify-center rounded-lg bg-red-600 text-[15px] font-semibold text-white hover:bg-red-700 disabled:opacity-60" wire:loading.attr="disabled" wire:target="closeAccount">{{ __('Close my account') }}</button>
                    </form>
                @endif
            </div>
        </div>
    @endif
</div>
