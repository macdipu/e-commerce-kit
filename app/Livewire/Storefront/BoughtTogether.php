<?php

namespace App\Livewire\Storefront;

use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Recommendations\FrequentlyBoughtTogether;
use App\Domain\Support\Money;
use App\Domain\Tracking\Tracking;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Frequently bought together" box under the product card. The browser only
 * sends which suggested products are ticked; the list, prices and stock are
 * worked out again on the server, and the cart uses its own prices.
 */
class BoughtTogether extends Component
{
    #[Locked]
    public int $productId;

    public function mount(int $productId): void
    {
        $this->productId = $productId;
    }

    /** @param array<int, mixed> $ids ticked suggestion ids */
    public function add(array $ids, CartService $cart, FrequentlyBoughtTogether $together): void
    {
        $product = Product::query()->visible()->findOrFail($this->productId);
        $offered = $together->for($product)->keyBy('id');
        $chosen = $offered->only(array_map('intval', array_slice($ids, 0, FrequentlyBoughtTogether::MAX)))->values();

        if ($chosen->isEmpty()) {
            $this->dispatch('hs-toast', message: __('Please select at least one more product.'), error: true);

            return;
        }

        if ($ask = collect([$product, ...$chosen->all()])->first(fn (Product $p) => app(OrderQuestions::class)->mustAnswer($p))) {
            $this->dispatch('hs-toast', message: __('“:name” has a question to answer first. Please add it from its own page.', ['name' => $ask->name]), error: true);

            return;
        }

        $items = [];
        try {
            foreach ([$product, ...$chosen->all()] as $item) {
                $cart->add($item, null, 1);
                $items[] = Tracking::item(Tracking::itemIdFor($item), $item->name, $item->price, 1);
            }
        } catch (\InvalidArgumentException $e) {
            $this->dispatch('hs-toast', message: $e->getMessage(), error: true);
        }

        if ($items === []) {
            return;
        }

        $this->dispatch('cart-updated', count: $cart->count(), subtotal: Money::format($cart->subtotal()));
        $this->dispatch('hs-toast', message: __(':count products added to cart', ['count' => count($items)]));
        $this->dispatch('hs-track', ...Tracking::shopEvent('AddToCart', [
            'value' => round(array_sum(array_map(fn ($i) => $i['price'] * $i['quantity'], $items)), 2),
            'items' => $items,
        ]));
    }

    public function render(FrequentlyBoughtTogether $together): View
    {
        $product = Product::query()->visible()->with('primaryImage')->find($this->productId);
        $suggestions = $product ? $together->for($product) : new Collection;

        return view('livewire.storefront.bought-together', compact('product', 'suggestions'));
    }
}
