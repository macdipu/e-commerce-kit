<?php

namespace App\Domain\Shipping;

use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\DeliveryZone;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use Illuminate\Support\Collection;

/**
 * The instant area check on the orders list: does the delivery area the order was charged for
 * (its delivery zone, e.g. "Inside Dhaka") match the area its thana / district belongs to today?
 * Same rule as DeliveryCalculator::zoneFor (thana → district → default zone), done for a whole
 * page at once with three small queries.
 */
class AreaCheck
{
    /**
     * @param  Collection<int, Order>  $orders
     * @return array<int, array{zone: string|null, expected: string|null, ok: bool}> by order id
     */
    public static function forOrders(Collection $orders): array
    {
        if ($orders->isEmpty()) {
            return [];
        }

        $zones = DeliveryZone::query()->get(['id', 'name', 'is_default', 'charge']);
        $names = $zones->pluck('name', 'id');
        $default = $zones->firstWhere('is_default', true) ?? $zones->sortByDesc('charge')->first();

        $thanas = Thana::query()->whereIn('id', $orders->pluck('thana_id')->filter()->unique())->get(['id', 'district_id', 'delivery_zone_id'])->keyBy('id');
        $districtIds = $orders->pluck('district_id')->merge($thanas->pluck('district_id'))->filter()->unique();
        $districts = District::query()->whereIn('id', $districtIds)->pluck('delivery_zone_id', 'id');

        $out = [];
        foreach ($orders as $order) {
            $thana = $order->thana_id ? $thanas->get($order->thana_id) : null;
            $expectedId = $thana ? ($thana->delivery_zone_id ?? $districts[$thana->district_id] ?? null) : null;
            $expectedId ??= ($order->district_id ? ($districts[$order->district_id] ?? null) : null) ?? $default?->id;

            $chargedId = $order->delivery_zone_id;
            $out[$order->id] = [
                'zone' => $chargedId ? ($names[$chargedId] ?? null) : null,
                'expected' => $expectedId ? ($names[$expectedId] ?? null) : null,
                // Unknown on either side is not flagged: only a real mismatch is.
                'ok' => ! $chargedId || ! $expectedId || (int) $chargedId === (int) $expectedId,
            ];
        }

        return $out;
    }
}
