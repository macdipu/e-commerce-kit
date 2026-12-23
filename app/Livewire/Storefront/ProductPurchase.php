<?php

namespace App\Livewire\Storefront;

use App\Domain\Bookings\Bookings;
use App\Domain\Cart\CartService;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAlert;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\ProductAlerts;
use App\Domain\Checkout\Models\OrderQuestion;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Support\Money;
use App\Domain\Tracking\Tracking;
use App\Domain\Wholesale\Wholesale;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Price, variation picker, quantity and the Buy Now / Add to Cart buttons on
 * the product page. Prices and stock always come from the database; the
 * browser only sends which variation and how many.
 */
class ProductPurchase extends Component
{
    #[Locked]
    public int $productId;

    /** Show the "Size chart" button (the chart itself is on the page around this box). */
    #[Locked]
    public bool $sizeChart = false;

    /** option id => selected value */
    public array $selected = [];

    public int $quantity = 1;

    /** The owner's own questions on this product ("Name to print"): question id => answer. */
    public array $answers = [];

    public ?string $message = null;

    /** Shows the "added to cart" confirmation. */
    public bool $added = false;

    /** "Tell me when it is back" / pre-order waitlist form. */
    public string $alertPhone = '';

    public string $alertName = '';

    public bool $alertDone = false;

    public function mount(int $productId, bool $sizeChart = false): void
    {
        $this->sizeChart = $sizeChart;
        $this->productId = $productId;
        $product = $this->product();
        $this->answers = OrderQuestions::blank($this->questions());
        $customer = app(CustomerAccounts::class)->current();
        $this->alertPhone = (string) $customer?->phone;
        $this->alertName = (string) $customer?->name;

        // Preselect the variant from the link (?variant=, used by ads/catalog feeds),
        // else the first in-stock variant (or the first one).
        if ($product->isVariable()) {
            $requested = (int) request()->query('variant', 0);
            $variant = ($requested ? $product->variants->firstWhere('id', $requested) : null)
                ?? $product->variants->first(fn ($v) => $product->sellsWithoutStock() || $v->stock > 0)
                ?? $product->variants->first();
            if ($variant) {
                foreach ($variant->optionValues as $value) {
                    $this->selected[$value->product_option_id] = $value->value;
                }
            }
        }
    }

    private function product(): Product
    {
        return once(fn () => Product::query()->visible()->with([
            'options.values',
            'variants' => fn ($q) => $q->where('is_active', true)->with('optionValues'),
            'bundleItems.component', 'bundleItems.componentVariant',
        ])->findOrFail($this->productId));
    }

    /** @return Collection<int, OrderQuestion> */
    private function questions(): Collection
    {
        return app(OrderQuestions::class)->forProduct($this->product());
    }

    private function variant(): ?ProductVariant
    {
        $product = $this->product();
        if (! $product->isVariable()) {
            return null;
        }

        return $product->variants->first(function (ProductVariant $v) {
            foreach ($v->optionValues as $value) {
                if (($this->selected[$value->product_option_id] ?? null) !== $value->value) {
                    return false;
                }
            }

            return $v->optionValues->isNotEmpty();
        });
    }

    public function select(int $optionId, string $value): void
    {
        $this->selected[$optionId] = $value;
        $this->message = null;
        $this->added = false;
        // The gallery shows the photo of the choice; when this exact combination is not sold, of any variation with the chosen value.
        $photo = $this->variant() ? $this->variant()->image_id
            : $this->product()->variants->first(fn (ProductVariant $v) => $v->image_id
                && $v->optionValues->contains(fn ($o) => $o->product_option_id === $optionId && $o->value === $value))?->image_id;
        // 0 = the cover: a choice without its own photo must not keep showing another colour.
        if ($this->product()->variants->contains(fn (ProductVariant $v) => $v->image_id !== null)) {
            $this->dispatch('hs-variation-photo', id: (int) $photo);
        }
        if ($track = Tracking::once('CustomizeProduct', 'product:'.$this->productId, function () {
            $product = $this->product();

            return ['items' => [Tracking::item(Tracking::itemIdFor($product), $product->name, $product->price)]];
        })) {
            $this->dispatch('hs-track', ...$track);
        }
    }

    public function increment(): void
    {
        $this->quantity = min($this->quantity + 1, $this->maxQuantity());
    }

    public function decrement(): void
    {
        $this->quantity = max(1, $this->quantity - 1);
    }

    private function available(): ?int
    {
        $product = $this->product();
        if ($product->isSoldOutToday()) {
            return 0;
        }
        if ($product->isBooking()) {
            return ($this->answers['booking'] ?? '') === '' ? null : (Bookings::find($product, $this->answers['booking'])['left'] ?? 0);
        }
        if ($product->sellsWithoutStock()) {
            return null;
        }
        if ($product->isVariable()) {
            return max(0, (int) $this->variant()?->stock);
        }

        return $product->availableStock();
    }

    private function maxQuantity(): int
    {
        return min(50, $this->available() ?? 50);
    }

    #[On('buy-now')]
    public function buyNow(): void
    {
        $this->addToCart(redirectToCheckout: true);
    }

    public function addToCart(bool $redirectToCheckout = false): void
    {
        $product = $this->product();
        $variant = $this->variant();

        if ($product->isVariable() && ! $variant) {
            $this->message = __('Please choose an option.');

            return;
        }
        $wrong = OrderQuestions::check($this->questions(), $this->answers)['errors'];
        $this->resetErrorBag();
        foreach ($wrong as $id => $text) {
            $this->addError('answers.'.$id, $text);
        }
        if ($wrong !== []) {
            $this->message = __('Please answer the questions above first.');

            return;
        }
        if ($product->isBooking() && ! Bookings::find($product, $this->answers['booking'] ?? null)) {
            $this->message = __('Please choose a time.');

            return;
        }
        $this->quantity = max(1, min($this->quantity, 50));
        $available = $this->available();
        if ($available !== null && $available < $this->quantity) {
            $this->message = $available > 0
                ? __('Only :count left in stock.', ['count' => $available])
                : __('Sorry, this is out of stock.');

            return;
        }

        $cart = app(CartService::class);
        try {
            $cart->add($product, $variant, $this->quantity, answers: $this->answers);
        } catch (\InvalidArgumentException $e) {
            $this->message = $e->getMessage();

            return;
        }

        if ($redirectToCheckout) {
            $this->redirectRoute('checkout');

            return;
        }

        $this->message = null;
        $this->added = true;
        $this->dispatch('cart-updated', count: $cart->count(), subtotal: Money::format($cart->subtotal()));
        $price = Wholesale::shown($product, $variant, $this->quantity) + OrderQuestions::extra($this->questions(), $this->answers);
        $this->dispatch('hs-track', ...Tracking::shopEvent('AddToCart', [
            'value' => round($price * $this->quantity / 100, 2),
            'items' => [Tracking::item(Tracking::itemIdFor($product, $variant), $product->name, $price, $this->quantity, $variant?->title)],
        ]));
    }

    /** Join the pre-order waitlist, or ask for an SMS when the product is back in stock. */
    public function joinAlert(ProductAlerts $alerts, CustomerAccounts $accounts): void
    {
        $this->validate([
            'alertPhone' => ['required', 'string', 'max:20'],
            'alertName' => ['nullable', 'string', 'max:120'],
        ], [], ['alertPhone' => __('mobile number'), 'alertName' => __('name')]);
        $key = 'product-alert:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->addError('alertPhone', __('Too many attempts. Please wait a minute and try again.'));

            return;
        }
        RateLimiter::hit($key, 600);

        // Only for products that really cannot be ordered now: coming soon (waitlist) or out of stock.
        // (The form is only shown then, but the browser could still call this directly.)
        $product = $this->product();
        $available = $this->available();
        if (! $product->isWaitlist() && ! ($available !== null && $available <= 0)) {
            $this->addError('alertPhone', __('This product is in stock. You can order it now.'));

            return;
        }
        // Daily limit per connection, on top of the 10-minute one above.
        if (! ProductAlerts::allowSignUpFrom(request()->ip())) {
            $this->addError('alertPhone', __('Too many sign-ups from here today. Please try again tomorrow.'));

            return;
        }

        try {
            $alerts->subscribe($product, $this->alertPhone, $product->isWaitlist() ? ProductAlert::WAITLIST : ProductAlert::BACK_IN_STOCK, $this->alertName, $accounts->current());
        } catch (\InvalidArgumentException $e) {
            $this->addError('alertPhone', $e->getMessage());

            return;
        }
        $this->alertDone = true;
    }

    /** The cart line for the chosen product/variation, if it is already in the cart. */
    private function cartItemId(): ?int
    {
        $cart = app(CartService::class)->current();
        if (! $cart) {
            return null;
        }

        return CartItem::query()->where('cart_id', $cart->id)->where('product_id', $this->productId)
            ->where('product_variant_id', $this->variant()?->id)->whereNull('landing_page_id')->value('id');
    }

    public function removeFromCart(): void
    {
        $cart = app(CartService::class);
        if ($id = $this->cartItemId()) {
            $cart->remove($id);
        }
        $this->added = false;
        $this->dispatch('cart-updated', count: $cart->count(), subtotal: Money::format($cart->subtotal()));
    }

    public function render(): View
    {
        $product = $this->product();
        $variant = $this->variant();
        $extra = OrderQuestions::extra($this->questions(), $this->answers);
        $usual = $variant->price ?? $product->price;
        $price = Wholesale::shown($product, $variant, max(1, $this->quantity));
        $compareAt = $price < $usual ? $usual : ($variant ? $variant->compare_at_price : $product->compare_at_price);
        $price += $extra;
        $compareAt = $compareAt !== null ? $compareAt + $extra : null;

        return view('livewire.storefront.product-purchase', [
            'product' => $product,
            'variant' => $variant,
            'price' => $price,
            'compareAt' => $compareAt,
            'available' => $this->available(),
            'breaks' => array_filter(Wholesale::signedIn()?->pricesOf($product->id, $variant?->id) ?? [], fn (int $from) => $from > 1, ARRAY_FILTER_USE_KEY),
            'questions' => $this->questions(),
            // With questions, the same product can be added again with another answer.
            'times' => Bookings::choices($product),
            'inCart' => ! $product->isBooking() && $this->questions()->isEmpty() && $this->cartItemId() !== null,
        ]);
    }
}
