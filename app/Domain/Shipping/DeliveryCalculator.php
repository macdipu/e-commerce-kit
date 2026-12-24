<?php

namespace App\Domain\Shipping;

use App\Domain\Catalog\Models\Product;
use App\Domain\Shipping\Models\DeliveryZone;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;

/**
 * Works out the delivery zone and charge for an address.
 * Order: thana override → district zone → default zone.
 */
class DeliveryCalculator
{
    public function zoneFor(?int $districtId, ?int $thanaId): ?DeliveryZone
    {
        if ($thanaId) {
            $thana = Thana::query()->with('zone', 'district.zone')->find($thanaId);
            if ($thana?->zone) {
                return $thana->zone;
            }
            if ($thana?->district?->zone) {
                return $thana->district->zone;
            }
        }
        if ($districtId && ($district = District::query()->with('zone')->find($districtId))?->zone) {
            return $district->zone;
        }

        return DeliveryZone::query()->where('is_default', true)->first()
            ?? DeliveryZone::query()->orderByDesc('charge')->first();
    }

    /** The zone while an address is being filled in: null until a district is chosen, if the shop has districts. */
    public function zoneForChoice(?int $districtId, ?int $thanaId): ?DeliveryZone
    {
        return $districtId || ! District::inUse() ? $this->zoneFor($districtId, $thanaId) : null;
    }

    /**
     * Charge in poisha for this zone and cart subtotal: free above the area's own limit, and free above
     * the shop-wide limit (Settings → Delivery & checkout → "Free delivery above a limit") for every area.
     */
    public function charge(?DeliveryZone $zone, int $subtotal, bool $freeDelivery = false): int
    {
        if (! $zone || $freeDelivery) {
            return 0;
        }
        if ($zone->free_delivery_over !== null && $subtotal >= $zone->free_delivery_over) {
            return 0;
        }
        $shopWide = self::shopFreeOver();
        if ($shopWide > 0 && $subtotal >= $shopWide) {
            return 0;
        }

        return $zone->charge;
    }

    /**
     * Charge in poisha for an order of these products, honouring each product's own
     * delivery setting (Admin → Products → Delivery charge):
     *
     * - "default" products use the area charge above (free above the area's threshold);
     * - "free" products add nothing;
     * - "fixed" products cost their own fixed charge, wherever the address is.
     *
     * One order is one parcel, so the order pays the highest of those charges once.
     * Free delivery from a coupon or landing page makes the whole order free.
     * Returns null when the charge depends on an address that is not known yet.
     *
     * @param  iterable<Product>  $products
     */
    public function chargeFor(?DeliveryZone $zone, iterable $products, int $subtotal, bool $freeDelivery = false): ?int
    {
        if ($freeDelivery) {
            return 0;
        }

        $charges = [];
        $needsArea = false;
        foreach ($products as $product) {
            $own = $product->deliveryChargeOverride();
            if ($own === null) {
                $needsArea = true;
            } else {
                $charges[] = $own;
            }
        }

        // No products, or at least one product that uses the area charge.
        if ($needsArea || $charges === []) {
            if (! $zone) {
                return null;
            }
            $charges[] = $this->charge($zone, $subtotal);
        }

        return max($charges);
    }

    /** Shop-wide "free delivery over" in poisha (0 = off). */
    public static function shopFreeOver(): int
    {
        return max(0, (int) settings('checkout.free_delivery_over', 0));
    }
}
