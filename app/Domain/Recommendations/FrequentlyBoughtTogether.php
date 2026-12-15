<?php

namespace App\Domain\Recommendations;

use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * "Frequently bought together" on the product page. No AI or machine learning:
 *  1. products the shop picked by hand for this product (admin → product → Frequently bought together);
 *  2. otherwise products that really were in the same orders at least MIN_ORDERS times;
 *  3. otherwise nothing, and the box is hidden.
 * Only simple, in-stock products are offered, so one click can add them without
 * choosing a size. Only ids are cached; prices and stock are always read fresh.
 */
class FrequentlyBoughtTogether
{
    public const MAX = 3;

    /** Shared orders needed before two products are suggested automatically. */
    public const MIN_ORDERS = 2;

    public const CACHE_TTL = 21600;

    public function __construct(private RelatedProducts $related) {}

    /** @return Collection<int, Product> */
    public function for(Product $product): Collection
    {
        if ($product->type !== ProductType::Simple || ! $product->inStock()) {
            return new Collection;
        }

        $ids = Cache::remember(self::cacheKey($product->id), self::CACHE_TTL, fn () => $this->ids($product));
        if ($ids === []) {
            return new Collection;
        }

        $products = Product::query()->visible()->where('type', ProductType::Simple->value)
            ->with('primaryImage')->whereIn('id', $ids)->get()->keyBy('id');

        return new Collection(array_values(array_filter(
            array_map(fn ($id) => $products->get($id), $ids),
            fn (?Product $p) => $p !== null && $p->inStock(),
        )));
    }

    public static function forget(int $productId): void
    {
        Cache::forget(self::cacheKey($productId));
    }

    private static function cacheKey(int $productId): string
    {
        return 'bought-together.'.$productId;
    }

    /** @return list<int> */
    private function ids(Product $product): array
    {
        $picked = $product->pairedProducts()->pluck('products.id')->map(fn ($id) => (int) $id)->all();
        if ($picked !== []) {
            return array_slice($picked, 0, self::MAX);
        }

        $together = $this->related->boughtWith($product, self::MAX * 3, self::MIN_ORDERS);
        $simple = Product::query()->where('type', ProductType::Simple->value)->whereIn('id', $together)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_slice(array_values(array_filter($together, fn ($id) => in_array($id, $simple, true))), 0, self::MAX);
    }
}
