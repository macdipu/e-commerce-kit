<?php

namespace App\Livewire\Storefront;

use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Promotions\Models\Promotion;
use App\Domain\Support\Money;
use App\Domain\Tracking\Tracking;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Bundle offers on a product page (Admin → Bundle offers → "Show on product
 * pages"). The browser only says which offer to add; the offer, its items and
 * prices are looked up again here, and the cart's PricingEngine applies the
 * bundle price itself, so nothing shown here decides what the customer pays.
 */
class ProductBundles extends Component
{
    #[Locked]
    public int $productId;

    public function mount(int $productId): void
    {
        $this->productId = $productId;
    }

    public function add(int $promotionId, CartService $cart): void
    {
        $bundle = $this->bundles()->firstWhere('promotion.id', $promotionId);
        if (! $bundle) {
            $this->dispatch('hs-toast', message: __('This offer is no longer available.'), error: true);

            return;
        }

        // All or nothing: a product with a question that must be answered cannot be added from here.
        if ($ask = collect($bundle['items'])->pluck('product')->first(fn ($p) => app(OrderQuestions::class)->mustAnswer($p))) {
            $this->dispatch('hs-toast', message: __('“:name” has a question to answer first. Please add it from its own page.', ['name' => $ask->name]), error: true);

            return;
        }

        $items = [];
        try {
            foreach ($bundle['items'] as $item) {
                $cart->add($item['product'], $item['variant'], $item['quantity']);
                $items[] = Tracking::item(Tracking::itemIdFor($item['product'], $item['variant']), $item['product']->name, $item['price'], $item['quantity']);
            }
        } catch (\InvalidArgumentException $e) {
            $this->dispatch('hs-toast', message: $e->getMessage(), error: true);
        }

        if ($items === []) {
            return;
        }

        $this->dispatch('cart-updated', count: $cart->count(), subtotal: Money::format($cart->subtotal()));
        $this->dispatch('hs-toast', message: __('Bundle added to cart'));
        $this->dispatch('hs-track', ...Tracking::shopEvent('AddToCart', [
            'value' => round(array_sum(array_map(fn ($i) => $i['price'] * $i['quantity'], $items)), 2),
            'items' => $items,
        ]));
    }

    /**
     * Offers whose every product can still be shown and bought.
     *
     * @return Collection<int, array{promotion: Promotion, items: non-empty-list<array{product: Product, variant: ProductVariant|null, quantity: int, price: int}>, normal: int, price: int}>
     */
    private function bundles(): Collection
    {
        $promotions = Promotion::forProductPage($this->productId);
        if ($promotions->isEmpty()) {
            return collect();
        }
        $rows = $promotions->flatMap(fn (Promotion $p) => (array) ($p->rule['items'] ?? []));
        $products = Product::query()->visible()->with('primaryImage')->whereIn('id', $rows->pluck('product_id')->unique())->get()->keyBy('id');
        $variants = ProductVariant::query()->whereIn('id', $rows->pluck('variant_id')->filter()->unique())->get()->keyBy('id');

        return $promotions->map(function (Promotion $promo) use ($products, $variants) {
            $items = [];
            foreach ((array) ($promo->rule['items'] ?? []) as $row) {
                $product = $products->get((int) $row['product_id']);
                $variant = ! empty($row['variant_id']) ? $variants->get((int) $row['variant_id']) : null;
                if (! $product || (! empty($row['variant_id']) && (! $variant || $variant->product_id !== $product->id))) {
                    return null; // a product was hidden or deleted: do not offer this bundle
                }
                $items[] = ['product' => $product, 'variant' => $variant, 'quantity' => max(1, (int) ($row['quantity'] ?? 1)), 'price' => (int) ($variant->price ?? $product->price)];
            }
            $normal = array_sum(array_map(fn ($i) => $i['price'] * $i['quantity'], $items));
            $price = (int) ($promo->rule['price'] ?? 0);

            return $items !== [] && $price > 0 && $normal > $price ? ['promotion' => $promo, 'items' => $items, 'normal' => $normal, 'price' => $price] : null;
        })->filter()->values();
    }

    public function render(): View
    {
        return view('livewire.storefront.product-bundles', ['bundles' => $this->bundles()]);
    }
}
