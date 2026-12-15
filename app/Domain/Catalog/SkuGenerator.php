<?php

namespace App\Domain\Catalog;

use Illuminate\Support\Facades\DB;

/**
 * Makes a SKU for a product or variation that was saved without one.
 * Order management systems such as EcomDrive match products by SKU, so every
 * product and every variation needs one (D-049). Products start with "P-",
 * variations with "V-"; the code is checked against both tables because an
 * order management system sees all SKUs as one list.
 */
final class SkuGenerator
{
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function make(string $prefix = 'P'): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 7; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $sku = strtoupper($prefix).'-'.$code;
        } while (self::taken($sku));

        return $sku;
    }

    /** A SKU made by make() (not typed by the owner). */
    public static function isGenerated(string $sku): bool
    {
        return (bool) preg_match('/^[PV]-['.self::ALPHABET.']{7}$/', $sku);
    }

    public static function taken(string $sku): bool
    {
        return DB::table('products')->where('sku', $sku)->exists()
            || DB::table('product_variants')->where('sku', $sku)->exists();
    }
}
