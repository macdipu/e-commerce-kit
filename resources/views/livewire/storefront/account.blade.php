@php use App\Domain\Support\Money; @endphp
<div>
    @if ($customer)
        {{-- Signed in --}}
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-white p-5 border border-line">
            <div class="flex min-w-0 items-center gap-3">
                <div class="relative shrink-0">
                    <label for="avatar-input" class="group relative block size-16 cursor-pointer overflow-hidden rounded-full bg-accent-50 text-accent-ink ring-2 ring-white focus-within:ring-accent" title="{{ __('Change profile picture') }}">
                        @if ($customer->avatarUrl())
                            <img src="{{ $customer->avatarUrl() }}" alt="{{ __('Your profile picture') }}" width="64" height="64" class="size-full object-cover">
                        @else
                            <span class="grid size-full place-items-center"><x-icon name="user" class="size-7" /></span>
                        @endif
                        <span class="absolute inset-x-0 bottom-0 bg-black/55 py-0.5 text-center text-[10px] font-semibold text-white opacity-90 group-hover:opacity-100">{{ __('Change') }}</span>
                        <span wire:loading.flex wire:target="avatar" class="absolute inset-0 items-center justify-center bg-white/80 text-[11px] font-semibold text-accent-ink">{{ __('Saving…') }}</span>
                    </label>
                    <input id="avatar-input" type="file" wire:model="avatar" accept="image/jpeg,image/png,image/webp" class="sr-only">
                </div>
                <div class="min-w-0">
                    <p class="truncate font-semibold text-ink">{{ $customer->name ?: __('Hello!') }}</p>
                    <p class="truncate text-[13px] text-muted">{{ $customer->phone ?? $customer->email }}</p>
                    @if ($customer->avatarUrl())
                        <button type="button" wire:click="removeAvatar" wire:confirm="{{ __('Remove your profile picture?') }}" class="mt-0.5 text-[12px] text-muted underline hover:text-red-600">{{ __('Remove picture') }}</button>
                    @else
                        <label for="avatar-input" class="mt-0.5 block cursor-pointer text-[12px] text-ink underline">{{ __('Add a profile picture') }}</label>
                    @endif
                    @if ($avatarSaved)<p class="text-[12px] text-emerald-700" role="status">{{ __('Profile picture saved.') }}</p>@endif
                    @error('avatar')<p class="hs-error">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('wishlist') }}" class="inline-flex h-11 items-center gap-1.5 rounded-full border border-stone-300 px-4 text-sm font-semibold text-ink hover:border-ink"><x-icon name="heart" class="size-4" /> {{ __('Wishlist') }}</a>
                <form method="post" action="{{ route('account.logout') }}">@csrf<button type="submit" class="inline-flex h-11 items-center rounded-full border border-stone-300 px-4 text-sm font-semibold text-ink-2 hover:bg-wash">{{ __('Sign out') }}</button></form>
            </div>
        </div>

        @if ($owed !== null)
            <div class="mt-6 flex flex-wrap justify-between gap-3 rounded-2xl bg-white p-5 border border-line">
                <div><p class="text-[13px] text-muted">{{ __('To pay on your account') }}</p><p class="shop-h2 text-[22px]!">{{ Money::format($owed) }}</p></div>
                <div><p class="text-[13px] text-muted">{{ __('You can still buy for') }}</p><p class="shop-h2 text-[22px]!">{{ Money::format(max(0, $customer->credit_limit - $owed)) }}</p></div>
            </div>
        @endif

        @if (! $customer->phone)
            {{-- Google account without a mobile number: orders are kept by mobile number. --}}
            <div class="mt-6 rounded-2xl bg-white p-5 border border-line sm:p-6">
                <h2 class="shop-h3">{{ __('Add your mobile number') }}</h2>
                <p class="mt-1 text-[14px] text-muted">{{ __('Your orders are saved with your mobile number. Add it once to see them here, and to keep access to your account if you ever lose your Google account.') }}</p>
                @if (! $smsReady)
                    <p class="mt-4 text-[14px] text-muted">{{ __('You can follow any order on the Track Order page with its order number.') }}</p>
                @elseif ($stage === 'phone')
                    <form wire:submit="sendCode" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                        <div class="flex-1"><x-account.field id="add-phone" :label="__('Mobile number')" icon="mobile" type="tel" inputmode="tel" autocomplete="tel" wire:model="phone" placeholder="01XXXXXXXXX" :error="$errors->first('phone')" /></div>
                        <div class="sm:w-44"><x-account.button target="sendCode">{{ __('Send code') }}</x-account.button></div>
                    </form>
                @else
                    <form wire:submit="verify" class="mt-4 space-y-3">
                        @if ($demoCode)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ __('Demo mode — no SMS is sent. Your code is') }} <strong>{{ $demoCode }}</strong></p>@endif
                        <x-account.field id="add-code" :label="__('Code we sent to :phone', ['phone' => $phone])" icon="lock" inputmode="numeric" autocomplete="one-time-code" maxlength="6" wire:model="code" :error="$errors->first('code')" />
                        <x-account.button target="verify">{{ __('Confirm') }}</x-account.button>
                        <button type="button" wire:click="changeNumber" class="w-full text-sm text-muted underline">{{ __('Use another number') }}</button>
                    </form>
                @endif
            </div>
        @endif

        <h2 class="mt-8 shop-h2 text-[22px]!">{{ __('My orders') }}</h2>
        @error('again')<p class="mt-3 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
        @if ($orders->isEmpty())
            <p class="mt-4 rounded-2xl bg-white p-6 text-center text-muted">{{ __('No orders yet.') }} <a href="{{ route('shop') }}" class="font-semibold text-accent-ink">{{ __('Start shopping') }}</a></p>
        @else
            <ul class="mt-4 divide-y divide-line overflow-hidden rounded-2xl bg-white border border-line">
                @foreach ($orders as $order)
                    <li class="flex flex-wrap items-center justify-between gap-3 p-4">
                        <div>
                            <p class="font-mono text-sm font-semibold text-ink">{{ $order->order_number }}</p>
                            <p class="text-[13px] text-muted">{{ $order->placed_at?->format('d M Y') }}</p>
                        </div>
                        <span class="rounded-full bg-stone-100 px-3 py-1 text-xs font-semibold text-ink-2">{{ $order->status->label() }}</span>
                        <span class="font-semibold text-ink">{{ Money::format($order->total) }}</span>
                        <a href="{{ route('orders.track', ['order' => $order->order_number, 'key' => $order->tracking_key]) }}" class="text-sm font-semibold text-ink underline underline-offset-2">{{ __('Track') }}</a>
                        <button type="button" wire:click="orderAgain({{ $order->id }})" wire:loading.attr="disabled" wire:target="orderAgain" class="text-sm font-semibold text-ink underline underline-offset-2" aria-label="{{ __('Order again') }}: {{ $order->order_number }}">{{ __('Order again') }}</button>
                    </li>
                @endforeach
            </ul>
            @if ($orders instanceof \Illuminate\Contracts\Pagination\Paginator && $orders->hasPages())
                <div class="mt-4">{{ $orders->links() }}</div>
            @endif
        @endif

        @if ($questions->isNotEmpty())
            <h2 class="mt-8 shop-h2 text-[22px]!">{{ __('My questions') }}</h2>
            <ul class="mt-4 space-y-3">
                @foreach ($questions as $q)
                    <li class="rounded-2xl bg-white p-4 border border-line">
                        <a href="{{ $q->product?->url() }}#questions" class="text-[13px] font-semibold text-accent-ink">{{ $q->product?->name }}</a>
                        <p class="mt-1 text-[14px] font-medium text-ink">{{ $q->question }}</p>
                        @if ($q->isAnswered())
                            <p class="mt-2 whitespace-pre-line rounded-xl bg-wash px-3 py-2 text-[14px] text-ink"><span class="font-semibold">{{ __('Shop') }}:</span> {{ $q->answer }}</p>
                        @else
                            <p class="mt-1 text-[12px] text-amber-700">{{ __('Waiting for the shop to reply') }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        <livewire:storefront.account-security />

    @elseif (! $codeOn && ! $passwordOn && ! $googleOn)
        <x-account.card :title="__('Sign in')" :subtitle="__('Signing in is not available right now. You can still order without an account.')">
            <a href="{{ route('shop') }}" class="flex h-12 w-full items-center justify-center rounded-full bg-accent font-semibold text-on-accent">{{ __('Start shopping') }}</a>
        </x-account.card>

    @elseif ($method === 'code' && $stage === 'code')
        {{-- Step 2: the code --}}
        <x-account.card :title="__('Enter the code')" :subtitle="__('We sent a 6-digit code to :phone.', ['phone' => $phone])" icon="chat">
            <form wire:submit="verify" class="space-y-4">
                @if ($demoCode)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ __('Demo mode — no SMS is sent. Your code is') }} <strong>{{ $demoCode }}</strong></p>@endif
                <div>
                    <label for="acc-code" class="sr-only">{{ __('Code') }}</label>
                    <input id="acc-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" wire:model="code" autofocus
                           class="h-14 w-full rounded-lg border border-line text-center font-mono text-[24px] tracking-[0.5em] text-ink focus:border-accent focus:ring-2 focus:ring-accent/15 focus:outline-none" placeholder="••••••">
                    @error('code')<p class="mt-1.5 text-[13px] text-red-600">{{ $message }}</p>@enderror
                </div>
                <x-account.button target="verify">{{ __('Sign in') }}</x-account.button>
                <div class="flex justify-between text-[14px]">
                    <button type="button" wire:click="changeNumber" class="text-muted underline">{{ __('Change number') }}</button>
                    <button type="button" wire:click="sendCode" class="font-semibold text-accent-ink">{{ __('Send again') }}</button>
                </div>
            </form>
        </x-account.card>

    @else
        {{-- Step 1: how to sign in --}}
        <x-account.card :title="__('Sign in')" :subtitle="$method === 'code' ? __('Enter your mobile number. We will text you a code. No password needed.') : __('Use your mobile number or email and your password.')">
            @if ($codeOn && $passwordOn)
                <div class="mb-5 grid grid-cols-2 gap-1 rounded-full bg-wash p-1 text-[14px] font-semibold" role="tablist">
                    <button type="button" role="tab" wire:click="useMethod('code')" :aria-selected="@js($method === 'code')" @class(['h-11 rounded-full transition', 'bg-white text-ink' => $method === 'code', 'text-muted' => $method !== 'code'])>{{ __('SMS code') }}</button>
                    <button type="button" role="tab" wire:click="useMethod('password')" :aria-selected="@js($method === 'password')" @class(['h-11 rounded-full transition', 'bg-white text-ink' => $method === 'password', 'text-muted' => $method !== 'password'])>{{ __('Password') }}</button>
                </div>
            @endif

            @if ($method === 'code' && $codeOn)
                <form wire:submit="sendCode" class="space-y-4">
                    <x-account.field id="acc-phone" :label="__('Mobile number')" icon="mobile" type="tel" inputmode="tel" autocomplete="tel" wire:model="phone" placeholder="01XXXXXXXXX" :error="$errors->first('phone')" />
                    <x-account.button target="sendCode">{{ __('Send code') }}</x-account.button>
                </form>
            @elseif ($passwordOn)
                <form wire:submit="passwordSignIn" class="space-y-4">
                    <x-account.field id="acc-login" :label="__('Mobile number or email')" icon="user" type="text" autocomplete="username" wire:model="login" placeholder="01XXXXXXXXX" :error="$errors->first('login')" />
                    <x-account.field id="acc-password" :label="__('Password')" icon="lock" :password="true" autocomplete="current-password" wire:model="password" :error="$errors->first('password')" />
                    <div class="flex items-center justify-end text-[14px]">
                        @if ($canRegister)<a href="{{ route('account.forgot') }}" class="font-semibold text-accent-ink">{{ __('Forgot password?') }}</a>@endif
                    </div>
                    <x-account.button target="passwordSignIn">{{ __('Sign in') }}</x-account.button>
                </form>
            @endif

            @if ($googleOn)
                @if ($codeOn || $passwordOn)
                    <div class="my-5 flex items-center gap-3 text-[13px] text-muted"><span class="h-px flex-1 bg-line"></span>{{ __('or') }}<span class="h-px flex-1 bg-line"></span></div>
                @endif
                <x-account.google />
            @endif
            @if (session('account_error'))<p class="mt-4 text-center text-[13px] text-red-600">{{ session('account_error') }}</p>@endif

            @if ($canRegister)
                <p class="mt-6 text-center text-[14px] text-muted">{{ __('New here?') }} <a href="{{ route('account.register') }}" class="font-semibold text-accent-ink">{{ __('Create an account') }}</a></p>
            @elseif ($codeOn)
                <p class="mt-6 text-center text-[13px] text-muted">{{ __('New here? Just sign in with a code: your account is made for you.') }}</p>
            @endif
        </x-account.card>
    @endif
</div>
