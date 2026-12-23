<?php

namespace App\Domain\Promotions;

use App\Domain\Cart\CartLine;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\GiftWrap;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\Models\CouponRedemption;
use App\Domain\Promotions\Models\Promotion;
use App\Domain\Shipping\DeliveryCalculator;
use App\Domain\Shipping\Models\DeliveryZone;
use App\Domain\Support\Money;
use Illuminate\Support\Collection;

/**
 * The ONE place that turns priced cart lines into a total. Used by the cart,
 * checkout, landing-page order forms and PlaceOrder, so what the customer
 * sees is exactly what the order stores.
 *
 * Order of operations:
 *   0. A customer group's own prices are in the lines already (Wholesale); 1 and 2 leave those lines alone
 *   1. Bundle offers (combo price, then quantity tiers) on the lines
 *   2. Coupon on what is left (never below zero)
 *   3. Delivery charge (free if the landing page or coupon says so,
 *      or above the zone's free-delivery threshold; products with their own
 *      "free" or "fixed" delivery setting: see DeliveryCalculator::chargeFor;
 *      nothing when the customer collects the order)
 *   4. Gift wrap, one price per order (no discount touches it)
 */
class PricingEngine
{
    public function __construct(private DeliveryCalculator $delivery) {}

    /** @param Collection<int, CartLine> $lines */
    public function quote(
        Collection $lines,
        ?string $couponCode = null,
        ?string $phone = null,
        ?DeliveryZone $zone = null,
        ?LandingPage $landingPage = null,
        bool $lockCoupon = false,
        bool $gift = false,
        bool $delivers = true,
    ): Quote {
        $lines = $lines->filter(fn (CartLine $l) => $l->purchasable)->values();
        $subtotal = (int) $lines->sum(fn (CartLine $l) => $l->total());

        // Wholesale prices are already lower: no offer or coupon comes off them.
        $retail = $lines->reject(fn (CartLine $l) => $l->wholesale)->values();
        $discounts = $this->offerDiscounts($retail, $landingPage);
        $offerTotal = array_sum(array_column($discounts, 'amount'));

        // Landing pages may auto-apply a coupon.
        $code = Coupon::normalizeCode($couponCode ?: $landingPage?->setting('coupon_code'));
        $coupon = null;
        $couponError = null;
        $freeDelivery = (bool) $landingPage?->setting('free_delivery', false);

        if ($code !== '') {
            $query = Coupon::query()->where('code', $code);
            $found = $lockCoupon ? $query->lockForUpdate()->first() : $query->first();
            $couponError = $this->couponProblem($found, $retail, $subtotal - $offerTotal, $phone, $landingPage);
            if ($couponError === null && $found) {
                $coupon = $found;
                if ($coupon->type === 'free_delivery') {
                    $freeDelivery = true;
                    $discounts[] = ['type' => 'coupon', 'label' => 'Coupon '.$coupon->code.' (free delivery)', 'amount' => 0, 'coupon_id' => $coupon->id];
                } else {
                    $amount = min($this->couponAmount($coupon, $retail), max(0, $subtotal - $offerTotal));
                    $discounts[] = ['type' => 'coupon', 'label' => 'Coupon '.$coupon->code, 'amount' => $amount, 'coupon_id' => $coupon->id];
                }
            }
        }

        $discountTotal = min($subtotal, array_sum(array_column($discounts, 'amount')));
        // Each product's own delivery setting (shop default / free / fixed) is applied here.
        $deliveryCharge = ! $delivers ? 0 : $this->delivery->chargeFor($zone, $lines->map(fn (CartLine $l) => $l->product), $subtotal - $discountTotal, $freeDelivery);

        return new Quote($lines, $subtotal, $discounts, $discountTotal, $freeDelivery, $deliveryCharge, $zone, $coupon, $couponError, $gift && GiftWrap::enabled() ? GiftWrap::price() : 0);
    }

    /**
     * @param  Collection<int, CartLine>  $lines
     * @return list<array{type: string, label: string, amount: int, promotion_id: int}>
     */
    private function offerDiscounts(Collection $lines, ?LandingPage $landingPage): array
    {
        if ($lines->isEmpty()) {
            return [];
        }

        $promotions = Promotion::query()->running()
            ->where(fn ($q) => $q->whereNull('landing_page_id')->when($landingPage, fn ($q) => $q->orWhere('landing_page_id', $landingPage->id)))
            ->orderByDesc('priority')->orderBy('id')->get();

        // Units still available for offers, per "product:variant" key.
        $remaining = [];
        $unitPrice = [];
        foreach ($lines as $line) {
            $remaining[$line->key()] = ($remaining[$line->key()] ?? 0) + $line->quantity;
            // Without add-ons: the same product can be in the cart with and without them, and offers are for the product.
            $unitPrice[$line->key()] = $line->unitPrice - $line->extra;
        }

        $result = [];

        foreach ($promotions->where('type', 'combo_price') as $promo) {
            $items = (array) ($promo->rule['items'] ?? []);
            $price = (int) ($promo->rule['price'] ?? 0);
            if ($items === [] || $price <= 0) {
                continue;
            }
            $sets = PHP_INT_MAX;
            $normal = 0;
            foreach ($items as $item) {
                $key = (int) $item['product_id'].':'.(int) ($item['variant_id'] ?? 0);
                $qty = max(1, (int) ($item['quantity'] ?? 1));
                if (! isset($remaining[$key])) {
                    $sets = 0;
                    break;
                }
                $sets = min($sets, intdiv($remaining[$key], $qty));
                $normal += $unitPrice[$key] * $qty;
            }
            if ($sets < 1 || $normal <= $price) {
                continue;
            }
            foreach ($items as $item) {
                $remaining[(int) $item['product_id'].':'.(int) ($item['variant_id'] ?? 0)] -= max(1, (int) ($item['quantity'] ?? 1)) * $sets;
            }
            $result[] = ['type' => 'offer', 'label' => $promo->name, 'amount' => ($normal - $price) * $sets, 'promotion_id' => $promo->id];
        }

        // Quantity tiers: only the single best tier offer applies.
        $best = null;
        foreach ($promotions->where('type', 'quantity_tier') as $promo) {
            $productIds = array_map('intval', (array) ($promo->rule['product_ids'] ?? []));
            $eligibleQty = 0;
            $eligibleValue = 0;
            foreach ($remaining as $key => $qty) {
                $productId = (int) explode(':', $key)[0];
                if ($qty > 0 && ($productIds === [] || in_array($productId, $productIds, true))) {
                    $eligibleQty += $qty;
                    $eligibleValue += $qty * $unitPrice[$key];
                }
            }
            $percent = 0;
            foreach ((array) ($promo->rule['tiers'] ?? []) as $tier) {
                if ($eligibleQty >= (int) $tier['min_qty']) {
                    $percent = max($percent, (int) $tier['percent_bp']);
                }
            }
            $amount = intdiv($eligibleValue * min($percent, 10000), 10000);
            if ($amount > 0 && ($best === null || $amount > $best['amount'])) {
                $best = ['type' => 'offer', 'label' => $promo->name, 'amount' => $amount, 'promotion_id' => $promo->id];
            }
        }
        if ($best) {
            $result[] = $best;
        }

        return $result;
    }

    /** Human-readable reason the coupon cannot be used, or null if it is valid. */
    private function couponProblem(?Coupon $coupon, Collection $lines, int $amountAfterOffers, ?string $phone, ?LandingPage $landingPage): ?string
    {
        if (! $coupon || ! $coupon->is_active) {
            return __('This coupon code is not valid.');
        }
        if ($coupon->starts_at && $coupon->starts_at->isFuture()) {
            return __('This coupon is not active yet.');
        }
        if ($coupon->ends_at && $coupon->ends_at->isPast()) {
            return __('This coupon has expired.');
        }
        if ($coupon->landing_page_id && $coupon->landing_page_id !== $landingPage?->id) {
            return __('This coupon is only valid on its campaign page.');
        }
        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            return __('This coupon has been fully used.');
        }
        if ($coupon->per_phone_limit !== null && $phone
            && CouponRedemption::query()->where('coupon_id', $coupon->id)->where('phone', $phone)->count() >= $coupon->per_phone_limit) {
            return __('You have already used this coupon.');
        }
        if ($amountAfterOffers < $coupon->min_subtotal) {
            return __('Add :amount more to use this coupon.', ['amount' => Money::format($coupon->min_subtotal - $amountAfterOffers)]);
        }
        if ($lines->isEmpty() && $coupon->type !== 'free_delivery') {
            return __('Coupons do not work together with your wholesale prices.');
        }
        if ($coupon->isScoped() && $this->eligibleValue($coupon, $lines) === 0) {
            return __('This coupon does not apply to the products in your cart.');
        }

        return null;
    }

    private function couponAmount(Coupon $coupon, Collection $lines): int
    {
        $base = $coupon->isScoped() ? $this->eligibleValue($coupon, $lines) : (int) $lines->sum(fn (CartLine $l) => $l->total());

        $amount = match ($coupon->type) {
            'percent' => intdiv($base * min($coupon->value, 10000), 10000),
            'fixed' => min($coupon->value, $base),
            default => 0,
        };

        return $coupon->max_discount !== null ? min($amount, $coupon->max_discount) : $amount;
    }

    private function eligibleValue(Coupon $coupon, Collection $lines): int
    {
        $productIds = array_map('intval', (array) $coupon->product_ids);
        $categoryIds = array_map('intval', (array) $coupon->category_ids);
        $inCategory = $categoryIds
            ? Product::query()->whereIn('id', $lines->map(fn (CartLine $l) => $l->product->id))
                ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $categoryIds))->pluck('id')->all()
            : [];

        return (int) $lines->filter(fn (CartLine $l) => in_array($l->product->id, $productIds, true) || in_array($l->product->id, $inCategory, true))
            ->sum(fn (CartLine $l) => $l->total());
    }
}
