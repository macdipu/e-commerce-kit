<?php

namespace App\Domain\Recommendations;

use App\Domain\Catalog\Models\Product;
use App\Domain\Orders\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * "You may also like" without any AI: products bought together in real orders
 * (last 180 days, cancelled/returned ignored), then best sellers from the same
 * category. Only ids are cached (6 h); cards are always loaded fresh so price
 * and stock are current.
 */
class RelatedProducts
{
    public const CACHE_TTL = 21600;

    /** @return Collection<int, Product> */
    public function for(Product $product, int $limit = 8): Collection
    {
        $ids = Cache::remember('related.'.$product->id, self::CACHE_TTL, fn () => $this->ids($product, $limit));
        if ($ids === []) {
            return new Collection;
        }

        $products = Product::query()->visible()->forCards()->whereIn('id', $ids)->get()->keyBy('id');

        return new Collection(array_values(array_filter(array_map(fn ($id) => $products->get($id), $ids))));
    }

    /**
     * Products that were in the same real orders as this one (last 180 days,
     * cancelled/returned ignored), most shared orders first, visible ones only.
     *
     * @return list<int>
     */
    public function boughtWith(Product $product, int $limit, int $minOrders = 1): array
    {
        $together = DB::table('order_items as a')
            ->join('order_items as b', fn ($j) => $j->on('a.order_id', '=', 'b.order_id')->whereColumn('b.product_id', '!=', 'a.product_id'))
            ->join('orders as o', 'o.id', '=', 'a.order_id')
            ->where('a.product_id', $product->id)
            ->whereNotNull('b.product_id')
            ->whereNotIn('o.status', OrderStatus::voidValues())
            ->where('o.placed_at', '>=', now()->subDays(180))
            ->groupBy('b.product_id')
            ->havingRaw('COUNT(DISTINCT a.order_id) >= ?', [max(1, $minOrders)])
            ->orderByRaw('COUNT(DISTINCT a.order_id) DESC')
            ->limit($limit)
            ->pluck('b.product_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $visible = Product::query()->visible()->whereIn('id', $together)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_filter($together, fn ($id) => in_array($id, $visible, true)));
    }

    /** @return list<int> */
    private function ids(Product $product, int $limit): array
    {
        $ids = $this->boughtWith($product, $limit);

        if (count($ids) < $limit) {
            $categoryIds = $product->categories()->pluck('categories.id');
            $fill = Product::query()->visible()
                ->whereKeyNot($product->id)
                ->whereNotIn('id', $ids)
                ->when($categoryIds->isNotEmpty(), fn ($q) => $q->whereHas('categories', fn ($c) => $c->whereIn('categories.id', $categoryIds)))
                ->orderByDesc('sold_count')
                ->limit($limit - count($ids))
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
            $ids = array_merge($ids, $fill);
        }

        return $ids;
    }
}
