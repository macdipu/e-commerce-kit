<?php

namespace App\Domain\Warranty;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use Carbon\CarbonImmutable;

/** How long a warranty is, and until when it covers something that was sold. It starts on the day of delivery. */
final class Warranty
{
    /** Orders whose goods the customer has (or had). */
    private const HANDED_OVER = [OrderStatus::Delivered, OrderStatus::PartialDelivered];

    public const MAX_MONTHS = 240;

    public static function length(?int $months, ?string $locale = null): ?string
    {
        return match (true) {
            ! $months => null,
            $months === 1 => __('1 month', [], $locale),
            $months === 12 => __('1 year', [], $locale),
            $months % 12 === 0 => __(':count years', ['count' => intdiv($months, 12)], $locale),
            default => __(':count months', ['count' => $months], $locale),
        };
    }

    /** Last day of the warranty, or null: no warranty, or not delivered yet. */
    public static function until(Order $order, OrderItem $item): ?CarbonImmutable
    {
        if (! $item->warranty_months || ! in_array($order->status, self::HANDED_OVER, true)) {
            return null;
        }
        $start = $order->delivered_at ?? $order->shipped_at ?? $order->placed_at;

        // 31 August + 6 months is 28 February, not 3 March.
        return CarbonImmutable::instance($start)->addMonthsNoOverflow($item->warranty_months)->endOfDay();
    }
}
