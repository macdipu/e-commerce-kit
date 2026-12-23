<?php

namespace App\Domain\Finance;

use App\Domain\Catalog\Models\Product;
use App\Domain\Orders\Models\Order;
use App\Domain\ShopTypes\Modules;

/**
 * VAT that is already inside the prices. The owner enters the rates (Settings → Business, and on a product); nothing
 * here knows or claims what the law asks. Rates are in hundredths of a percent (750 = 7.5%) and are saved with each
 * order, so a new rate never changes an old order. Totals never change: this only says how much of them is VAT.
 */
final class Vat
{
    /** The rate of a product sold now; null while VAT is switched off. */
    public static function rateFor(Product $product): ?int
    {
        return Modules::on('vat') ? $product->vat_rate ?? self::setting('rate') : null;
    }

    /** For the delivery charge and gift wrap of an order placed now. */
    public static function chargesRate(): ?int
    {
        return Modules::on('vat') ? self::setting('charges_rate') : null;
    }

    private static function setting(string $key): int
    {
        return max(0, min(10000, (int) settings('vat.'.$key, 0)));
    }

    /** The VAT inside an amount: ৳115 at 15% holds ৳15. */
    public static function inside(float|int $amount, int $rate): float
    {
        return $amount * $rate / (10000 + $rate);
    }

    /** VAT in the total of an order as it was sold (poisha). An order discount lowers it in proportion. */
    public static function of(Order $order): int
    {
        $goods = max(0, $order->total - $order->delivery_charge - $order->gift_charge);
        $vat = self::inside($order->delivery_charge + $order->gift_charge, (int) $order->charges_vat_rate);
        foreach ($order->items as $item) {
            $vat += $order->subtotal > 0 ? self::inside($item->line_total * $goods / $order->subtotal, (int) $item->vat_rate) : 0;
        }

        return (int) round($vat);
    }

    /** "7.5" → 750, "" → null. The text was checked with RULE. */
    public static function parse(string $percent): ?int
    {
        return trim($percent) === '' ? null : (int) round((float) trim($percent) * 100);
    }

    public const RULE = ['nullable', 'regex:/^\d{1,2}(\.\d{1,2})?$/'];

    public static function text(?int $rate): string
    {
        return $rate === null ? '' : rtrim(rtrim(number_format($rate / 100, 2, '.', ''), '0'), '.');
    }
}
