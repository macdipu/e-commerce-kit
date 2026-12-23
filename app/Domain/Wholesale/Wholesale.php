<?php

namespace App\Domain\Wholesale;

use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\Models\Customer;
use App\Domain\ShopTypes\Modules;
use App\Domain\Wholesale\Models\CustomerGroup;

/**
 * Which prices a customer gets. In the shop only a customer who is signed in gets their group's prices: a typed
 * phone number proves nothing. Staff orders and counter sales go by the customer's number.
 * Wholesale prices are already lower, so offers and coupons do not come off them again (PricingEngine).
 */
class Wholesale
{
    public const MAX_QUANTITY = 5000;

    public static function of(?Customer $customer): ?CustomerGroup
    {
        return $customer?->customer_group_id !== null && Modules::on('wholesale') ? $customer->group : null;
    }

    public static function signedIn(): ?CustomerGroup
    {
        return Modules::on('wholesale') ? self::of(app(CustomerAccounts::class)->current()) : null;
    }

    public static function forPhone(?string $phone): ?CustomerGroup
    {
        return $phone !== null && Modules::on('wholesale') ? self::of(Customer::query()->where('phone', $phone)->first()) : null;
    }

    /** Most units of one line: shoppers get more with wholesale prices, staff whenever the shop sells wholesale. */
    public static function most(bool $staff = false): int
    {
        return ($staff ? Modules::on('wholesale') : self::signedIn() !== null) ? self::MAX_QUANTITY : CartService::MAX_QUANTITY;
    }

    /** The group's price for one unit, or null when it is not lower than the usual price. */
    public static function price(?CustomerGroup $group, Product $product, ?ProductVariant $variant, int $quantity, int $usual): ?int
    {
        if (! $group) {
            return null;
        }
        $price = null;
        foreach ($group->pricesOf($product->id, $variant?->id) as $from => $fixed) {
            if ($quantity >= $from) {
                $price = $fixed;
            }
        }
        $price ??= $usual - intdiv($usual * min($group->discount_bp, 10000), 10000);

        return $price < $usual ? $price : null;
    }

    /**
     * What product cards show the visitor: lowest and highest price, and the price crossed out.
     *
     * @return array{0: int, 1: int, 2: int|null}
     */
    public static function onCard(Product $product): array
    {
        [$min, $max] = $product->priceRange();
        $group = self::signedIn();
        if (! $group) {
            return [$min, $max, $product->compare_at_price > $product->price ? $product->compare_at_price : null];
        }
        $variants = $product->isVariable() ? $product->variants->where('is_active', true) : collect();
        $prices = $variants->isEmpty()
            ? collect([self::price($group, $product, null, 1, $product->price) ?? $product->price])
            : $variants->map(fn (ProductVariant $v) => self::price($group, $product, $v, 1, $v->price) ?? $v->price);

        return [(int) $prices->min(), (int) $prices->max(), $prices->min() < $min ? $min : null];
    }

    /** One product or variation as the visitor pays it. */
    public static function shown(Product $product, ?ProductVariant $variant = null, int $quantity = 1): int
    {
        $usual = $variant->price ?? $product->price;

        return self::price(self::signedIn(), $product, $variant, $quantity, $usual) ?? $usual;
    }
}
