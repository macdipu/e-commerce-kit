<?php

namespace App\Domain\Handover;

use App\Domain\ShopTypes\Modules;

/**
 * How an order reaches the customer (orders.handover). Anything but a delivery has no address, no delivery
 * charge and no courier, and goes from "ready" straight to "handed over".
 */
final class Handover
{
    public const DELIVERY = 'delivery';

    public const PICKUP = 'pickup';

    /** @return array<string, string> what can be chosen for a new order today: key => name for staff */
    public static function options(): array
    {
        return [self::DELIVERY => self::label(self::DELIVERY)] + (Modules::on('pickup') ? [self::PICKUP => self::label(self::PICKUP)] : []);
    }

    public static function allowed(string $handover): bool
    {
        return isset(self::options()[$handover]);
    }

    public static function label(string $handover): string
    {
        return $handover === self::PICKUP ? 'Collect from the shop' : 'Delivery';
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
