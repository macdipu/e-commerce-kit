<?php

namespace App\Livewire\Storefront;

use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use App\Domain\Tracking\Tracking;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Slide-in shopping cart (opened from the floating cart and the header cart).
 * Prices always come from CartService; the browser only says which line and how many.
 */
class CartDrawer extends Component
{
    /** Contents load only once the drawer is opened (no extra queries on every page). */
    public bool $opened = false;

    #[On('cart-updated')]
    public function refreshCart(): void
    {
        // Re-render with the latest cart.
    }

    public function increment(int $itemId, CartService $cart): void
    {
        $line = $cart->lines()->firstWhere('itemId', $itemId);
        if ($line) {
            $this->change($cart, $itemId, min(50, $line->quantity + 1));
        }
    }

    public function decrement(int $itemId, CartService $cart): void
    {
        $line = $cart->lines()->firstWhere('itemId', $itemId);
        if ($line) {
            $this->change($cart, $itemId, $line->quantity - 1);
        }
    }

    public function remove(int $itemId, CartService $cart): void
    {
        $track = Tracking::removalEvent($cart, $itemId);
        $this->change($cart, $itemId, 0);
        if ($track) {
            $this->dispatch('hs-track', ...$track);
        }
    }

    private function change(CartService $cart, int $itemId, int $quantity): void
    {
        try {
            $cart->update($itemId, $quantity);
        } catch (\InvalidArgumentException $e) {
            $this->dispatch('hs-toast', message: $e->getMessage(), error: true);
        }
        $this->dispatch('cart-updated', count: $cart->count(), subtotal: Money::format($cart->subtotal()));
    }

    public function render(CartService $cart): View
    {
        if (! $this->opened) {
            return view('livewire.storefront.cart-drawer', ['lines' => collect(), 'subtotal' => 0, 'suggestions' => collect(), 'wa' => null, 'waText' => null]);
        }
        $lines = $cart->lines();
        $subtotal = (int) $lines->sum(fn (CartLine $l) => $l->total());
        $inCart = $lines->map(fn (CartLine $l) => $l->product->id)->all();

        $suggestions = Product::query()->visible()->where('type', 'simple')->whereNotIn('id', $inCart)
            ->orderByDesc('sold_count')->limit(8)->with('primaryImage')->get();

        $wa = ($w = Phone::normalize(settings('business.whatsapp'))) ? Phone::toE164Digits($w) : null;
        $waText = $lines->isEmpty() ? null : __('I want to order:')."\n"
            .$lines->map(fn (CartLine $l) => '• '.$l->name().($l->variantTitle() ? ' ('.$l->variantTitle().')' : '').' × '.$l->quantity.' = '.Money::format($l->total()))->implode("\n")
            ."\n".__('Total').': '.Money::format($subtotal);

        return view('livewire.storefront.cart-drawer', compact('lines', 'subtotal', 'suggestions', 'wa', 'waText'));
    }
}
