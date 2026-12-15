{{-- Cart link with a live item count (updated by the "cart-updated" browser event). --}}
@php $cartCount = app(\App\Domain\Cart\CartService::class)->count(); @endphp
@if ($mobile ?? false)
    <a href="{{ route('cart') }}" x-data="{ count: {{ $cartCount }} }" x-on:cart-updated.window="count = $event.detail.count" x-on:click.prevent="$dispatch('open-cart')"
       class="relative flex flex-col items-center gap-0.5 pt-2 pb-1.5">
        <x-icon name="bag" class="size-[22px]" />{{ __('Cart') }}
        <span x-text="count" class="absolute top-1 left-1/2 ml-1 grid min-w-4 place-items-center rounded-full bg-[#232930] px-1 text-[10px] leading-4 font-bold text-white">{{ $cartCount }}</span>
    </a>
@else
    <a href="{{ route('cart') }}" x-data="{ count: {{ $cartCount }} }" x-on:cart-updated.window="count = $event.detail.count"
       class="relative grid size-10 place-items-center rounded-full text-stone-700 hover:bg-stone-100" aria-label="{{ __('Cart') }}">
        <x-icon name="cart" />
        <span x-show="count > 0" x-text="count" @if (! $cartCount) x-cloak @endif class="absolute -top-0.5 -right-0.5 grid min-w-5 place-items-center rounded-full bg-accent px-1 text-[11px] leading-5 font-bold text-white">{{ $cartCount }}</span>
    </a>
@endif
