<?php

namespace App\Domain\Catalog;

use App\Domain\Catalog\Models\Product;
use App\Domain\Content\HomeLayout;

/**
 * "Featured on home page": featured products come first in the home page's "All products" grid
 * (and first in the shop's default order). That grid shows HomeLayout::count('all_products')
 * products (Settings → Storefront: 10/20/30/40), so at most that many can be featured: more would
 * not all reach the home page and the owner would not see why.
 */
final class FeaturedProducts
{
    /** How many products may be featured: as many as the home page grid shows. */
    public static function limit(): int
    {
        return max(1, HomeLayout::count('all_products'));
    }

    /** Products featured now (trashed ones do not count). */
    public static function count(?int $except = null): int
    {
        return Product::query()->where('is_featured', true)->when($except, fn ($q) => $q->whereKeyNot($except))->count();
    }

    /** May one more product (not $productId) be featured? */
    public static function hasRoom(?int $productId = null): bool
    {
        return self::count($productId) < self::limit();
    }

    /** The message shown when the limit is reached. */
    public static function fullMessage(): string
    {
        return 'Already '.self::limit().' products are featured, as many as the home page shows. '
            .'Turn one off first, or show more products in Settings → Storefront → Home page.';
    }
}
