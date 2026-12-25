<?php

namespace App\Domain\Content;

use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * The shop window on the home page: a few products on a shelf, in up to three tabs
 * (the owner's picks, products under a price, bundles). Only products that can be bought now are
 * shown. The owner chooses products in Settings → Storefront; the rest is filled in by itself and
 * changes once a day.
 */
final class ShopWindow
{
    public const ON = 'storefront.window_on';

    /** Chosen product ids, best first. */
    public const PRODUCTS = 'storefront.window_products';

    /** Poisha; 0 = no "Under …" tab. */
    public const UNDER = 'storefront.window_under';

    public const UNDER_DEFAULT = 50000;

    public const MAX_PRODUCTS = 12;

    /** Products on the shelf in each tab. */
    public const SHOWN = 4;

    public static function on(): bool
    {
        return (bool) settings(self::ON, true);
    }

    /** @return list<int> */
    public static function chosen(): array
    {
        return self::sanitizeProducts(settings(self::PRODUCTS));
    }

    /** @return list<int> */
    public static function sanitizeProducts(mixed $raw): array
    {
        $ids = array_map('intval', array_filter(is_array($raw) ? $raw : [], 'is_numeric'));

        return array_slice(array_values(array_unique(array_filter($ids, fn (int $id) => $id > 0))), 0, self::MAX_PRODUCTS);
    }

    public static function under(): int
    {
        $under = settings(self::UNDER, self::UNDER_DEFAULT);

        return is_numeric($under) ? max(0, (int) $under) : self::UNDER_DEFAULT;
    }

    /**
     * The tabs that have something to show. Empty when the window is off or the shop has nothing to sell yet.
     *
     * @return array<string, array{label: string, products: Collection<int, Product>}>
     */
    public static function tabs(): array
    {
        if (! self::on()) {
            return [];
        }

        $ids = self::chosen();
        $chosen = $ids === [] ? collect() : self::sellable()->whereIn('id', $ids)->get()
            ->sortBy(fn (Product $p) => array_search($p->id, $ids, true))->values()->toBase();
        $under = self::under();
        $isBundle = fn (Product $p): bool => $p->isBundle();

        $tabs = [
            'picks' => [
                'label' => __('Our picks'),
                'products' => $chosen->isNotEmpty() ? $chosen->take(self::SHOWN) : self::fill($chosen, self::sellable()),
            ],
            'under' => [
                'label' => __('Under :price', ['price' => Money::format($under)]),
                'products' => $under > 0
                    ? self::fill($chosen->reject($isBundle)->filter(fn (Product $p) => $p->price < $under), self::sellable()->where('price', '<', $under)->where('type', '!=', ProductType::Bundle->value))
                    : collect(),
            ],
            'bundles' => [
                'label' => __('Gift bundles'),
                'products' => self::fill($chosen->filter($isBundle), self::sellable()->where('type', ProductType::Bundle->value)),
            ],
        ];

        return array_filter($tabs, fn (array $tab) => $tab['products']->isNotEmpty());
    }

    /**
     * Where the product stands in its photo, as CSS percentages, so it can stand on the shelf without
     * the white border around it. Null: show the whole photo. Measured once for each photo.
     *
     * @return array{ratio: float, width: float, height: float, left: float, top: float}|null
     */
    public static function frame(ProductImage $image): ?array
    {
        $path = $image->sizes['card'] ?? $image->path;

        return rescue(fn () => Cache::rememberForever('window-photo.'.md5($path), fn () => self::measure((string) Storage::disk(config('ecom.media_disk'))->get($path)) ?? []), []) ?: null;
    }

    /** @return array{ratio: float, width: float, height: float, left: float, top: float}|null */
    public static function measure(string $bytes): ?array
    {
        $full = $bytes === '' ? false : @imagecreatefromstring($bytes);
        if (! $full) {
            return null;
        }
        // A small copy is exact enough (about 1%) and quick to read.
        $small = imagescale($full, 120);
        if (! $small) {
            return null;
        }
        imagepalettetotruecolor($small);
        [$w, $h] = [imagesx($small), imagesy($small)];
        [$left, $top, $right, $bottom] = [$w, $h, -1, -1];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($small, $x, $y);
                $seeThrough = (($c >> 24) & 0x7F) > 100;
                if (! $seeThrough && min(($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF) < 240) {
                    $left = min($left, $x);
                    $right = max($right, $x);
                    $top = min($top, $y);
                    $bottom = max($bottom, $y);
                }
            }
        }
        if ($right < $left) {
            return null;
        }
        [$bw, $bh] = [$right - $left + 1, $bottom - $top + 1];

        return [
            'ratio' => round($bw / $bh, 4),
            'width' => round(100 * $w / $bw, 2),
            'height' => round(100 * $h / $bh, 2),
            'left' => round(-100 * $left / $bw, 2),
            'top' => round(-100 * $top / $bh, 2),
        ];
    }

    /** @return Builder<Product> */
    private static function sellable(): Builder
    {
        return Product::query()->visible()->available()->whereHas('primaryImage')->with(Product::cardRelations());
    }

    /**
     * The chosen products first, then others: featured and best-selling first, each from a different
     * category when possible.
     *
     * @param  Collection<int, Product>  $first
     * @param  Builder<Product>  $rest
     * @return Collection<int, Product>
     */
    private static function fill(Collection $first, Builder $rest): Collection
    {
        $first = $first->take(self::SHOWN)->values();
        $missing = self::SHOWN - $first->count();
        if ($missing === 0) {
            return $first;
        }
        $more = $rest->whereNotIn('id', $first->pluck('id'))->with('categories:id')
            ->orderByDesc('is_featured')->orderByDesc('sold_count')->inRandomOrder((string) now()->format('Ymd'))
            ->limit(24)->get()->toBase();
        $varied = $more->unique(fn (Product $p) => $p->categories->first()->id ?? 'none-'.$p->id);

        return $first->concat($varied->concat($more)->unique('id')->take($missing))->values();
    }
}
