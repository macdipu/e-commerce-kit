<?php

namespace App\Domain\Catalog;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductRedirect;
use Illuminate\Support\Facades\Route;

/**
 * Product links (D-060): the optional short link (shop.com/eid-panjabi) and old links.
 *
 * A short link is one word of lowercase letters, numbers and dashes. It may never be a
 * word the shop already uses (cart, checkout, admin, a file in public/ …), so a product
 * can never hide a real page. Old slugs and short links are remembered and send
 * shoppers to the product's current address.
 */
final class ProductLinks
{
    public const PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public const MAX = 100;

    /** Words kept free even when no route uses them yet. */
    private const ALWAYS_RESERVED = [
        'admin', 'api', 'app', 'assets', 'build', 'css', 'js', 'img', 'images', 'storage', 'vendor', 'livewire',
        'up', 'index', 'index-php', 'favicon-ico', 'login', 'logout', 'register', 'home', 'products', 'product',
        'category', 'categories', 'pages', 'page', 'landing', 'order', 'orders', 'pay', 'payment', 'payments',
        'webhook', 'webhooks', 'agent', 'feeds', 'sitemap', 'robots', 'preview', 'setup', 'install', 'update',
    ];

    /** Why this short link cannot be used, or null when it is fine. */
    public static function problem(string $path, ?int $productId = null): ?string
    {
        if ($path === '') {
            return null;
        }
        if (mb_strlen($path) > self::MAX || ! preg_match(self::PATTERN, $path)) {
            return 'Use only lowercase English letters, numbers and dashes, e.g. eid-panjabi.';
        }
        if (self::isReserved($path)) {
            return 'The shop already uses “'.$path.'” for its own pages. Choose another word.';
        }
        if (Product::withTrashed()->where('custom_path', $path)->whereKeyNot($productId ?? 0)->exists()) {
            return 'Another product already uses this short link.';
        }

        return null;
    }

    /** A word any route, the admin, or a public file already uses. */
    public static function isReserved(string $path): bool
    {
        if (in_array($path, self::ALWAYS_RESERVED, true) || $path === trim((string) config('hellosquare.admin_path'), '/')) {
            return true;
        }
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $first = explode('/', trim($route->uri(), '/'))[0];
            // "{slug}" style parts match anything and are not words.
            if ($first !== '' && ! str_contains($first, '{') && strtolower(preg_replace('/\.[a-z]+$/', '', $first)) === $path) {
                return true;
            }
        }

        return file_exists(public_path($path)) || glob(public_path($path.'.*')) !== [];
    }

    /** The product whose short link this is (visible products only). */
    public static function byShortLink(string $path): ?Product
    {
        if (! preg_match(self::PATTERN, $path)) {
            return null;
        }

        return Product::query()->visible()->where('custom_path', $path)->first();
    }

    /** Where an old link leads now, or null. */
    public static function redirectFor(string $path): ?string
    {
        $product = ProductRedirect::query()->where('path', $path)->first()?->product;

        return $product && Product::query()->visible()->whereKey($product->id)->exists() ? $product->url() : null;
    }

    /**
     * Remember the old addresses of a product whose slug or short link just changed. A path a
     * product now uses itself is never kept as somebody's old link.
     */
    public static function remember(Product $product): void
    {
        $old = [];
        if ($product->wasChanged('slug') && filled($product->getOriginal('slug'))) {
            $old[] = 'products/'.$product->getOriginal('slug');
        }
        if ($product->wasChanged('custom_path') && filled($product->getOriginal('custom_path'))) {
            $old[] = (string) $product->getOriginal('custom_path');
        }
        foreach ($old as $path) {
            ProductRedirect::query()->updateOrCreate(['path' => $path], ['product_id' => $product->id]);
        }
        self::forgetLive($product);
    }

    /** The product's current addresses are live, so no old link may point elsewhere from them. */
    public static function forgetLive(Product $product): void
    {
        ProductRedirect::query()->whereIn('path', array_filter([
            'products/'.$product->slug,
            $product->custom_path,
        ]))->delete();
    }
}
