<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\ProductFilters;
use App\Domain\Checkout\GiftWrap;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\CustomerApi\Present;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Handover\Handover;
use App\Domain\Handover\OpeningHours;
use App\Domain\Reviews\Models\Review;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use App\Domain\Support\Money;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Storefront\CategoryController;
use App\Http\Controllers\Storefront\SearchController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** What the shop is and what it sells. */
class CatalogController extends Controller
{
    /** Everything an app needs to know before its first screen. */
    public function shop(CustomerAccounts $accounts, OrderQuestions $questions): JsonResponse
    {
        return response()->json([
            'name' => (string) settings('business.name', config('app.name')),
            'tagline' => (string) settings('business.tagline', ''),
            'phone' => settings('business.phone'),
            'url' => url('/'),
            'locale' => app()->getLocale(),
            'currency' => Money::currency(),
            'open' => (bool) settings('shop.open', true),
            'taking_orders' => (bool) settings('shop.open', true) && OpeningHours::isOpen(),
            'sign_in' => [
                'code' => $accounts->codeEnabled(),
                'password' => $accounts->passwordEnabled(),
                'register' => $accounts->canCreatePasswordAccounts(),
            ],
            'checkout' => [
                'min_order' => Present::money(max(0, (int) settings('checkout.min_order_amount', 0))),
                'district_required' => settings('checkout.require_district', true) && District::inUse(),
                'thana_required' => settings('checkout.require_thana', false) && District::inUse(),
                'note' => (bool) settings('checkout.show_note', true),
                'gift_wrap' => GiftWrap::enabled() ? Present::money(GiftWrap::price()) : null,
                'pickup_address' => Handover::pickupAddress() ?: null,
                'questions' => Present::questions($questions->forOrder()),
            ],
        ]);
    }

    /** Districts, or the thanas of one district (?district_id=). */
    public function areas(Request $request): JsonResponse
    {
        $district = (int) $request->query('district_id', '0');
        $query = $district > 0
            ? Thana::query()->where('district_id', $district)->orderByDesc('is_metro')
            : District::query();

        return response()->json([$district > 0 ? 'thanas' : 'districts' => $query->where('is_active', true)->orderBy('name')->get(['id', 'name', 'name_bn'])]);
    }

    /** The whole tree at once: an app shows it as a menu. */
    public function categories(): JsonResponse
    {
        $all = Category::query()->active()->ordered()->get()->groupBy(fn (Category $c) => (int) $c->parent_id);
        $tree = function (int $parent) use (&$tree, $all): array {
            return $all->get($parent, collect())->map(fn (Category $c) => [
                'name' => $c->name, 'slug' => $c->slug, 'image' => ($image = $c->imageUrl()) ? url($image) : null, 'children' => $tree($c->id),
            ])->values()->all();
        };

        return response()->json(['categories' => $tree(0)]);
    }

    /** The list, a category or a search, with the same filters in the address as the website (ProductFilters). */
    public function products(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string'],
            'category' => ['nullable', 'string'],
            'sort' => ['nullable', 'string', 'in:'.implode(',', CategoryController::SORTS)],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
        ]);
        $q = Str::limit(trim((string) $request->query('q', '')), 100, '');
        $query = $q !== '' ? SearchController::query($q) : Product::query()->visible();
        $children = collect();
        if (filled($slug = $request->query('category'))) {
            $category = Category::query()->active()->where('slug', $slug)->first();
            abort_unless($category !== null, 404);
            $query->whereHas('categories', fn ($c) => $c->whereIn('categories.id', Category::withSubs([$category->id])[$category->id]));
            $children = $category->children()->where('is_active', true)->get();
        }
        if ($request->boolean('offers')) {
            $query->whereColumn('compare_at_price', '>', 'price');
        }
        $filters = ProductFilters::apply($query, $request, $children);

        $sort = $request->query('sort');
        if ($sort !== null || $q === '') {
            $query->reorder();
            match ($sort) {
                'newest' => $query->latest('published_at'),
                'price_asc' => $query->orderBy('price'),
                'price_desc' => $query->orderByDesc('price'),
                default => $query->orderByDesc('is_featured')->orderByDesc('sold_count')->latest('published_at'),
            };
        }
        // Without this, products that sort the same could show up on two pages.
        $page = $query->orderByDesc('products.id')->forCards()->paginate((int) $request->query('per_page', '24'));

        return response()->json([
            'products' => collect($page->items())->map(Present::card(...))->all(),
            'paging' => Present::paging($page),
            'filters' => [
                'price' => $filters->bounds, // whole currency units: ?min=&max=
                'brands' => $filters->brands, // ?brand[]=
                'options' => $filters->options, // ?o[]=<key>
                'details' => $filters->details, // ?d[<slug>][]=<key>
            ],
        ]);
    }

    public function product(string $slug): JsonResponse
    {
        return response()->json(['product' => Present::product($this->find($slug))]);
    }

    public function reviews(string $slug): JsonResponse
    {
        $page = Review::query()->published()->where('product_id', $this->find($slug)->id)->latest()->latest('id')->paginate(10);

        return response()->json([
            'reviews' => collect($page->items())->map(fn (Review $r) => [
                'id' => $r->id, 'name' => $r->name, 'rating' => $r->rating, 'body' => $r->body, 'reply' => $r->reply, 'verified' => $r->is_verified,
                'images' => array_map(fn (array $i) => array_map(url(...), $i), $r->imageUrls()), 'at' => $r->created_at?->toIso8601String(),
            ])->all(),
            'paging' => Present::paging($page),
        ]);
    }

    private function find(string $slug): Product
    {
        return Product::query()->visible()->where('slug', $slug)->firstOrFail();
    }
}
