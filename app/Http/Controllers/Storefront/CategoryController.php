<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\ProductFilters;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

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
        $filters = ProductFilters::apply($query, $request, $children);

        return view('storefront.category', [
            'offers' => $offers,
            'category' => null,
            'children' => $children,
            'products' => $this->sorted($query, $request)->paginate($this->perPage($request))->withQueryString(),
            'sort' => $this->sortKey($request),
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
        $filters = ProductFilters::apply($query, $request, $children);

        return view('storefront.category', [
            'category' => $category->load('parent'),
            'children' => $children,
            'products' => $this->sorted($query, $request)->paginate($this->perPage($request))->withQueryString(),
            'sort' => $this->sortKey($request),
            'filters' => $filters,
            'perPage' => $this->perPage($request),
        ]);
    }

    private function perPage(Request $request): int
    {
        $n = (int) $request->query('per_page', 24);

        return in_array($n, self::PER_PAGE, true) ? $n : 24;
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
