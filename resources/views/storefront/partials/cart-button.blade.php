{{-- Cart in the phone bottom bar, with a live item count (updated by the "cart-updated" browser event). --}}
@php $cartCount = app(\App\Domain\Cart\CartService::class)->count(); @endphp
<a href="{{ route('cart') }}" x-data="{ count: {{ $cartCount }} }" x-on:cart-updated.window="count = $event.detail.count" x-on:click.prevent="$dispatch('open-cart')"
   class="flex h-16 flex-col items-center justify-center gap-1 text-muted">
    <span class="relative"><x-icon name="bag" class="size-6" />
        <span x-text="count" x-show="count > 0" @if (! $cartCount) x-cloak @endif class="shop-dot -top-1.5! -right-2.5!">{{ $cartCount }}</span></span>{{ __('Cart') }}
</a>
