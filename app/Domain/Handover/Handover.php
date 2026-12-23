<?php

namespace App\Domain\Handover;

use App\Domain\Handover\Models\DiningTable;
use App\Domain\ShopTypes\Modules;

/**
 * How an order reaches the customer (orders.handover). Anything but a delivery has no address, no delivery
 * charge and no courier, and goes from "ready" straight to "handed over".
 */
final class Handover
{
    public const DELIVERY = 'delivery';

    public const PICKUP = 'pickup';

    public const TABLE = 'table';

    /** @return array<string, string> what staff can choose for a new order today: key => name for staff */
    public static function options(): array
    {
        return [self::DELIVERY => self::label(self::DELIVERY)]
            + (Modules::on('pickup') ? [self::PICKUP => self::label(self::PICKUP)] : [])
            + (Modules::on('restaurant') && DiningTable::query()->where('is_active', true)->exists() ? [self::TABLE => self::label(self::TABLE)] : []);
    }

    /** @return array<string, string> what this shopper can choose, translated; a table only after scanning its code */
    public static function shopperOptions(): array
    {
        $table = AtTable::current();
        $names = [self::DELIVERY => __('Delivery'), self::PICKUP => __('Collect from the shop'), self::TABLE => __('At table :name', ['name' => $table?->name])];

        return array_intersect_key($names, array_diff_key(self::options(), $table ? [] : [self::TABLE => true]));
    }

    public static function allowed(string $handover): bool
    {
        return isset(self::options()[$handover]);
    }

    public static function label(string $handover): string
    {
        return match ($handover) {
            self::PICKUP => 'Collect from the shop',
            self::TABLE => 'At a table',
            default => 'Delivery',
        };
    }

    /** Where the rest of the money is paid, for the customer. */
    public static function payLabel(string $handover): string
    {
        return match ($handover) {
            self::PICKUP => __('To pay when you collect'),
            self::TABLE => __('To pay at the shop'),
            default => __('To pay on delivery'),
        };
    }

    /** Where to collect (Settings → Delivery & checkout), or the shop's own address. */
    public static function pickupAddress(): string
    {
        return trim((string) (settings('checkout.pickup_address') ?: settings('business.address', '')));
    }

    /** Opening times or directions, in the owner's words. */
    public static function pickupNote(): string
    {
        return trim((string) settings('checkout.pickup_note', ''));
    }
}
