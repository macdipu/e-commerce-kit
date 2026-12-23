<?php

namespace App\Livewire\Storefront;

use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use App\Domain\Tracking\Tracking;
use App\Domain\Wholesale\Wholesale;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class CartPage extends Component
{
    public function increment(int $itemId, CartService $cart): void
    {
        $line = $cart->lines()->firstWhere('itemId', $itemId);
        if ($line) {
            $cart->update($itemId, min($line->quantity + 1, $line->available ?? Wholesale::most()));
            $this->dispatchCount($cart);
        }
    }

    public function decrement(int $itemId, CartService $cart): void
    {
        $line = $cart->lines()->firstWhere('itemId', $itemId);
        if ($line && $line->quantity > 1) {
            $cart->update($itemId, $line->quantity - 1);
            $this->dispatchCount($cart);
        }
    }

    public function remove(int $itemId, CartService $cart): void
    {
        $track = Tracking::removalEvent($cart, $itemId);
        $cart->remove($itemId);
        $this->dispatchCount($cart);
        if ($track) {
            $this->dispatch('hs-track', ...$track);
        }
    }

    private function dispatchCount(CartService $cart): void
    {
        $this->dispatch('cart-updated', count: $cart->count());
    }

    public function render(): View
    {
        $lines = app(CartService::class)->lines();

        return view('livewire.storefront.cart-page', [
            'lines' => $lines,
            'subtotal' => (int) $lines->filter(fn (CartLine $l) => $l->purchasable)->sum(fn (CartLine $l) => $l->total()),
            'blocked' => $lines->contains(fn (CartLine $l) => ! $l->purchasable || ! $l->hasEnoughStock()),
        ]);
    }
}
