<?php

namespace App\Domain\Cart;

use App\Domain\Bookings\Bookings;
use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Landing\LandingOffers;
use App\Domain\Wholesale\Models\CustomerGroup;
use App\Domain\Wholesale\Wholesale;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The visitor's cart, identified by a random cookie token (works for guests).
 * Lines store product + variation + quantity only; prices are computed from
 * the catalog every time (lines()), so a tampered request cannot change them.
 */
class CartService
{
    public const COOKIE = 'hs_cart';

    public const MAX_QUANTITY = 50;

    public const MAX_LINES = 30;

    private ?Cart $cart = null;

    /** A mobile app names its cart in a header instead of a cookie: false = use the cookie. */
    private string|false|null $given = false;

    /** From now on this is the visitor's cart (null: they have none yet). */
    public function useToken(?string $token): void
    {
        $this->given = $token;
        $this->cart = null;
    }

    public function token(): ?string
    {
        // An app's cart made in this same request is known before its header comes back.
        $token = $this->given === false ? request()->cookie(self::COOKIE) : ($this->cart->token ?? $this->given);

        return is_string($token) && preg_match('/^[A-Za-z0-9]{40}$/', $token) ? $token : null;
    }

    /** The current cart, or null if the visitor has none (no DB write). */
    public function current(): ?Cart
    {
        if ($this->cart) {
            return $this->cart;
        }
        $token = $this->token();

        return $this->cart = $token ? Cart::query()->where('token', $token)->first() : null;
    }

    /** The current cart, creating it (and its cookie) if needed. */
    public function currentOrCreate(): Cart
    {
        if ($cart = $this->current()) {
            return $cart;
        }

        $this->cart = Cart::query()->create([
            'token' => Str::random(40),
            'customer_id' => app(CustomerAccounts::class)->current()?->id,
            'expires_at' => now()->addDays(30),
        ]);
        Cookie::queue(Cookie::make(self::COOKIE, $this->cart->token, 60 * 24 * 30, httpOnly: true, sameSite: 'lax'));

        return $this->cart;
    }

    /** @param  array<int|string, mixed>  $answers  question id => answer, for the owner's own questions on this product */
    public function add(Product $product, ?ProductVariant $variant, int $quantity, ?int $landingPageId = null, array $answers = []): CartItem
    {
        $this->assertPurchasable($product, $variant);
        $checked = OrderQuestions::check(app(OrderQuestions::class)->forProduct($product), $answers);
        if ($checked['errors'] !== []) {
            throw new InvalidArgumentException($product->name.': '.reset($checked['errors']));
        }
        $time = $answers['booking'] ?? null;
        $answers = $checked['input'];
        if ($product->isBooking()) {
            if (! Bookings::find($product, $time)) {
                throw new InvalidArgumentException(__('Please choose a time.'));
            }
            $answers['booking'] = $time;
        }
        $answersKey = $answers === [] ? '' : sha1((string) json_encode($answers));
        $quantity = max(1, min($quantity, Wholesale::most()));
        $cart = $this->currentOrCreate();
        if (! $cart->customer_id && ($customer = app(CustomerAccounts::class)->current())) {
            $cart->forceFill(['customer_id' => $customer->id])->save();
        }

        return DB::transaction(function () use ($cart, $product, $variant, $quantity, $landingPageId, $answers, $answersKey) {
            $item = CartItem::query()->where('cart_id', $cart->id)
                ->where('product_id', $product->id)
                ->where('product_variant_id', $variant?->id)
                ->where('answers_key', $answersKey)
                ->lockForUpdate()->first();

            if ($item) {
                $item->quantity = min($item->quantity + $quantity, Wholesale::most());
                if ($landingPageId) {
                    $item->landing_page_id = $landingPageId;
                }
                $item->save();

                return $item;
            }

            if (CartItem::query()->where('cart_id', $cart->id)->count() >= self::MAX_LINES) {
                throw new InvalidArgumentException(__('Your cart is full.'));
            }

            return CartItem::query()->create([
                'cart_id' => $cart->id,
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
                'quantity' => $quantity,
                'landing_page_id' => $landingPageId,
                'answers' => $answers ?: null,
                'answers_key' => $answersKey,
            ]);
        });
    }

    /** Set an exact quantity (0 removes). Only lines of the visitor's own cart can be changed. */
    public function update(int $itemId, int $quantity): void
    {
        $cart = $this->current();
        if (! $cart) {
            return;
        }
        $item = CartItem::query()->where('cart_id', $cart->id)->find($itemId);
        if (! $item) {
            return;
        }
        if ($quantity <= 0) {
            $item->delete();

            return;
        }
        $item->update(['quantity' => min($quantity, Wholesale::most())]);
    }

    public function remove(int $itemId): void
    {
        $this->update($itemId, 0);
    }

    public function clear(): void
    {
        $this->current()?->items()->delete();
    }

    public function count(): int
    {
        $cart = $this->current();

        return $cart ? (int) $cart->items()->sum('quantity') : 0;
    }

    /**
     * Priced lines from the database. Hidden/deleted products are marked
     * not purchasable so the cart page can show them and checkout can refuse.
     *
     * @return Collection<int, CartLine>
     */
    public function lines(): Collection
    {
        $cart = $this->current();
        if (! $cart) {
            return collect();
        }

        $items = $cart->items()->with([
            'product' => fn ($q) => $q->withTrashed()->with(['primaryImage', 'bundleItems.component', 'bundleItems.componentVariant']),
            'variant.image',
        ])->get();

        $group = Wholesale::signedIn();

        return $items->map(fn (CartItem $item) => self::price($item->product, $item->variant, $item->quantity, $item->id, $item->landing_page_id, $item->answers ?? [], $group))->values();
    }

    public function subtotal(): int
    {
        return (int) $this->lines()->sum(fn (CartLine $l) => $l->total());
    }

    /**
     * Price one product/variation from the catalog. When $landingPageId is given
     * and that landing page is live and offers this item, its offer price is used.
     *
     * @param  array<int|string, mixed>  $answers  question id => answer
     * @param  CustomerGroup|null  $group  whose wholesale prices apply (Wholesale)
     */
    public static function price(Product $product, ?ProductVariant $variant, int $quantity, ?int $itemId = null, ?int $landingPageId = null, array $answers = [], ?CustomerGroup $group = null, bool $staff = false): CartLine
    {
        $offer = $landingPageId ? LandingOffers::offerPrice($landingPageId, $product->id, $variant?->id) : null;

        $purchasable = ! $product->trashed() && $product->isVisible()
            && (! $product->isVariable() || ($variant && $variant->is_active && $variant->product_id === $product->id))
            && ($product->isVariable() || ! $variant)
            && ! $product->isWaitlist() && $product->kindIsOn();

        if ($variant) {
            $available = $product->isSoldOutToday() ? 0 : ($product->sellsWithoutStock() ? null : max(0, $variant->stock));
        } else {
            $available = $product->availableStock();
        }

        $booking = isset($answers['booking']) ? Bookings::find($product, $answers['booking'], $staff) : null;
        if (isset($answers['booking']) && $product->isBooking()) {
            $available = $booking['left'] ?? 0;
        }
        $questions = $answers === [] ? collect() : app(OrderQuestions::class)->forProduct($product);
        $extra = OrderQuestions::extra($questions, $answers);
        $usual = $variant->price ?? $product->price;
        $special = Wholesale::price($group, $product, $variant, $quantity, $offer ?? $usual);
        $compareAt = $offer !== null || $special !== null ? $usual : ($variant ? $variant->compare_at_price : $product->compare_at_price);

        return new CartLine(
            itemId: $itemId,
            product: $product,
            variant: $variant,
            quantity: $quantity,
            unitPrice: ($special ?? $offer ?? $usual) + $extra,
            compareAtPrice: $compareAt !== null ? $compareAt + $extra : null,
            available: $available,
            purchasable: $purchasable,
            landingPageId: $offer !== null ? $landingPageId : null,
            answerInput: $answers,
            answers: $booking ? [Bookings::answer($booking['text']), ...OrderQuestions::copy($questions, $answers) ?? []] : ($answers === [] ? null : OrderQuestions::copy($questions, $answers)),
            extra: $extra,
            wholesale: $special !== null,
            booking: $booking,
        );
    }

    private function assertPurchasable(Product $product, ?ProductVariant $variant): void
    {
        if ($product->trashed() || ! $product->isVisible()) {
            throw new InvalidArgumentException(__('This product is not available.'));
        }
        if ($product->isVariable() && (! $variant || $variant->product_id !== $product->id || ! $variant->is_active)) {
            throw new InvalidArgumentException(__('Please choose an option.'));
        }
        if (! $product->isVariable() && $variant) {
            throw new InvalidArgumentException(__('This product is not available.'));
        }
        if (! $product->kindIsOn()) {
            throw new InvalidArgumentException(__('This product is not available.'));
        }
        if ($product->isWaitlist()) {
            throw new InvalidArgumentException(__('This product is coming soon. Join the waitlist to hear when you can order.'));
        }
    }
}
