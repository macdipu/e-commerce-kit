<?php

namespace App\Domain\ShopTypes;

use App\Domain\Catalog\Models\SizeChart;

/**
 * Parts only some shops need, each with one switch (Settings → Shop setup). Off: its menu item, pages and
 * boxes are hidden, in the admin and in the shop. Nothing is deleted, so switching on again brings all back.
 * Only list a module here when it is built. Routes use the "module:<key>" middleware.
 */
class Modules
{
    public const LIST = [
        'size-charts' => ['name' => 'Size charts', 'about' => 'A table of sizes on the product page, for clothes and shoes.'],
    ];

    public static function on(string $key): bool
    {
        return isset(self::LIST[$key]) && (bool) settings('modules.'.$key, true);
    }

    /** Does the shop already have something in it? */
    public static function inUse(string $key): bool
    {
        return match ($key) {
            'size-charts' => SizeChart::query()->exists(),
            default => false,
        };
    }
}
