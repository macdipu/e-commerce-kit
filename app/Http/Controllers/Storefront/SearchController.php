<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\ProductFilters;
use App\Domain\Support\Money;
use App\Domain\Wholesale\Wholesale;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Product search with MariaDB FULLTEXT (fast for thousands of products,
 * no Elasticsearch needed). Very short words fall back to LIKE.
 * suggest() feeds the live dropdown under the search box while the shopper types.
 */
class SearchController extends Controller
{
    public function __invoke(Request $request): View
    {
        $q = self::term($request);
        $products = $filters = null;
        if ($q !== '') {
            $query = self::query($q)->forCards();
            $filters = ProductFilters::apply($query, $request, collect());
            $products = $query->paginate(24)->withQueryString();
        }

        return view('storefront.search', ['q' => $q, 'products' => $products, 'filters' => $filters]);
    }

    /** Top matches as JSON for the live search dropdown. */
    public function suggest(Request $request): JsonResponse
    {
        $q = self::term($request);
        if (mb_strlen($q) < 2) {
            return response()->json(['items' => []]);
        }
        $items = self::query($q)->forCards()->limit(8)->get()->map(function (Product $p) {
            [$min, $max, $old] = Wholesale::onCard($p);

            return [
                'name' => $p->name,
                'url' => $p->url(),
                'image' => $p->primaryImage?->url('thumb'),
                'price' => Money::format($min).($max > $min ? ' – '.Money::format($max) : ''),
                'compare' => ! $p->isVariable() && $old !== null ? Money::format($old) : null,
            ];
        });

        return response()->json(['items' => $items])->header('Cache-Control', 'private, max-age=60');
    }

    private static function term(Request $request): string
    {
        return Str::limit(trim((string) $request->query('q', '')), 100, '');
    }

    /** @return Builder<Product> */
    public static function query(string $q): Builder
    {
        $words = array_filter(preg_split('/\s+/u', $q) ?: [], fn ($w) => mb_strlen($w) >= 3);
        $boolean = implode(' ', array_map(fn ($w) => '+'.preg_replace('/[+\-><()~*"@]+/', '', $w).'*', $words));

        return Product::query()->visible()
            ->where(function ($query) use ($q, $boolean) {
                if (trim($boolean, '+* ') !== '') {
                    $query->whereFullText(['name', 'short_description'], $boolean, ['mode' => 'boolean']);
                }
                $query->orWhere('name', 'like', '%'.addcslashes($q, '%_\\').'%')
                    ->orWhere('sku', $q);
            })
            ->orderByDesc('sold_count');
    }
}
