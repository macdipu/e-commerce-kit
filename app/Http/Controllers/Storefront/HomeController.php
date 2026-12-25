<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\HomeBlocks;
use App\Domain\Content\HomeLayout;
use App\Domain\Content\Models\Banner;
use App\Domain\Content\ShopWindow;
use App\Domain\Reviews\Models\Review;
use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        // The owner's section order (Settings → Storefront); switched-off sections are not even loaded.
        $order = array_values(array_filter(HomeLayout::order(), HomeLayout::on(...)));
        $on = fn (string $key): bool => in_array($key, $order, true);
        $none = new Collection;

        // Each section loads on its own: if one fails, the error is logged and only that
        // section is left out, so the home page itself still opens.
        $section = fn (bool $show, Closure $load, mixed $empty = null): mixed => $show ? rescue($load, $empty ?? $none) : ($empty ?? $none);

        $categories = $section($on('categories'), fn () => Category::query()->active()->whereNull('parent_id')->ordered()->limit(16)->get());

        // "Top selling": the best sellers, shown as wide cards.
        $topSelling = $section($on('best_sellers'), fn () => Product::query()->visible()->orderByDesc('sold_count')->latest('published_at')->limit(HomeLayout::count('best_sellers'))->get());

        // One product carousel per home-page category (up to 10 products each).
        // Products from the category and its active sub-categories.
        $rows = $section($on('category_rows'), function () {
            $main = Category::query()->active()->where('show_on_home', true)->whereNull('parent_id')->ordered()->limit(4)->get();
            $subs = Category::withSubs($main->pluck('id'));

            return $main->map(fn (Category $c) => [
                'category' => $c,
                'products' => Product::query()->visible()
                    ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $subs[$c->id]))
                    ->orderByDesc('sold_count')->limit(10)->get(),
            ])->filter(fn ($row) => $row['products']->isNotEmpty())->values()->toBase();
        }, collect());

        // "All products" grid, with Load more.
        $more = $section($on('all_products'), fn () => Product::query()->visible()->orderByDesc('is_featured')->latest('published_at')->limit(HomeLayout::count('all_products'))->get());

        // The owner's own "chosen products" sections, in the order they were chosen.
        $ownIds = collect(HomeBlocks::all())->filter(fn ($b, $key) => $on($key) && $b['kind'] === 'products')->pluck('products')->flatten()->unique()->all();
        $ownProducts = $section($ownIds !== [], fn () => Product::query()->visible()->whereIn('id', $ownIds)->get());

        // Card data (image, variants, bundle parts) for every list in one go, instead of once per list.
        rescue(fn () => (new Collection(array_merge($topSelling->all(), $more->all(), $ownProducts->all(), ...$rows->map(fn ($r) => $r['products']->all())->all())))
            ->load(Product::cardRelations()));

        $showHero = $on('hero');
        $window = $on('window') ? rescue(ShopWindow::tabs(...), []) : [];
        $heroBanners = $section($showHero, fn () => Banner::query()->live('home_hero')->limit(6)->get());
        $sideBanner = $showHero ? rescue(fn () => Banner::query()->live('home_side')->first()) : null;
        $wideBanner = $on('wide_banner') ? rescue(fn () => Banner::query()->live('home_middle')->first()) : null;

        $testimonials = $section($on('reviews'), fn () => Review::query()->published()->where('rating', '>=', 4)
            ->whereRaw('LENGTH(body) >= 20')->latest()->limit(9)->get(['id', 'name', 'avatar_path', 'rating', 'body', 'is_verified', 'source']));

        return view('storefront.home', compact('order', 'categories', 'topSelling', 'rows', 'more', 'heroBanners', 'sideBanner', 'wideBanner', 'testimonials', 'showHero', 'ownProducts', 'window'));
    }
}
