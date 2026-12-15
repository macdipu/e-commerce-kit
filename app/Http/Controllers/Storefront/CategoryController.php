<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class CategoryController extends Controller
{
    public const SORTS = ['popular', 'newest', 'price_asc', 'price_desc'];

    public const PER_PAGE = [12, 24, 36, 48];

    /** Products sold at least this many times carry the "Best Selling" flag. */
    public const BEST_SELLING_FROM = 300;

    /** All products ("Shop"). */
    public function index(Request $request): View
    {
        $query = Product::query()->visible()->forCards();
        // "Offer Zone": products sold below their regular price.
        if ($offers = $request->boolean('offers')) {
            $query->whereColumn('compare_at_price', '>', 'price');
        }
        $children = Category::query()->active()->whereNull('parent_id')->ordered()->get();
        [$bounds, $filters] = $this->filter($query, $request, $children);

        return view('storefront.category', [
            'offers' => $offers,
            'category' => null,
            'children' => $children,
            'products' => $this->sorted($query, $request)->paginate($this->perPage($request))->withQueryString(),
            'sort' => $this->sortKey($request),
            'bounds' => $bounds,
            'filters' => $filters,
            'perPage' => $this->perPage($request),
        ]);
    }

    public function show(Request $request, Category $category): View
    {
        abort_unless($category->is_active, 404);

        // Include products from active sub-categories (one level deep is typical).
        $childIds = $category->children()->where('is_active', true)->pluck('id');
        $ids = $childIds->push($category->id)->all();

        $query = Product::query()->visible()->forCards()->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids));
        $children = $category->children()->where('is_active', true)->orderBy('position')->get();
        [$bounds, $filters] = $this->filter($query, $request, $children);

        return view('storefront.category', [
            'category' => $category->load('parent'),
            'children' => $children,
            'products' => $this->sorted($query, $request)->paginate($this->perPage($request))->withQueryString(),
            'sort' => $this->sortKey($request),
            'bounds' => $bounds,
            'filters' => $filters,
            'perPage' => $this->perPage($request),
        ]);
    }

    private function perPage(Request $request): int
    {
        $n = (int) $request->query('per_page', 24);

        return in_array($n, self::PER_PAGE, true) ? $n : 24;
    }

    /**
     * Sidebar filters: sub-category (?sub[]=slug), price in taka (?min=&max=), flags (?flag[]=best|new|offer).
     * Returns the price bounds of the unfiltered list (for the slider) and the active filters.
     *
     * @param  Builder<Product>  $query
     * @param  Collection<int, Category>  $children
     * @return array{0: array{min: int, max: int}, 1: array{sub: list<string>, min: ?int, max: ?int, flag: list<string>}}
     */
    private function filter(Builder $query, Request $request, $children): array
    {
        $bounds = ['min' => (int) floor((clone $query)->min('price') / 100), 'max' => (int) ceil((clone $query)->max('price') / 100)];

        $sub = array_values(array_intersect(array_filter((array) $request->query('sub', []), 'is_string'), $children->pluck('slug')->all()));
        if ($sub !== []) {
            $ids = $children->whereIn('slug', $sub)->pluck('id');
            $query->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids));
        }
        $min = is_numeric($request->query('min')) ? max(0, (int) $request->query('min')) : null;
        $max = is_numeric($request->query('max')) ? max(0, (int) $request->query('max')) : null;
        if ($min !== null && $min > $bounds['min']) {
            $query->where('price', '>=', $min * 100);
        }
        if ($max !== null && $max < $bounds['max']) {
            $query->where('price', '<=', $max * 100);
        }
        $flag = array_values(array_intersect(array_filter((array) $request->query('flag', []), 'is_string'), ['best', 'new', 'offer']));
        if ($flag !== []) {
            $query->where(function (Builder $q) use ($flag) {
                if (in_array('best', $flag, true)) {
                    $q->orWhere('sold_count', '>=', self::BEST_SELLING_FROM);
                }
                if (in_array('new', $flag, true)) {
                    $q->orWhere('published_at', '>=', now()->subDays(14));
                }
                if (in_array('offer', $flag, true)) {
                    $q->orWhereColumn('compare_at_price', '>', 'price');
                }
            });
        }

        return [$bounds, ['sub' => $sub, 'min' => $min, 'max' => $max, 'flag' => $flag]];
    }

    private function sortKey(Request $request): string
    {
        $sort = (string) $request->query('sort', 'popular');

        return in_array($sort, self::SORTS, true) ? $sort : 'popular';
    }

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    private function sorted(Builder $query, Request $request): Builder
    {
        return match ($this->sortKey($request)) {
            'newest' => $query->latest('published_at'),
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            default => $query->orderByDesc('is_featured')->orderByDesc('sold_count')->latest('published_at'),
        };
    }
}
