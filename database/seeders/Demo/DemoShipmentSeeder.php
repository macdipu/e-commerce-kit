<?php

namespace Database\Seeders\Demo;

use App\Domain\Orders\Models\Order;
use App\Domain\Settings\AppMode;
use App\Domain\Shipping\Models\Shipment;
use Illuminate\Database\Seeder;

/**
 * Sample courier parcels for demo orders that were sent, so "Courier performance"
 * and the parcel cards have something to show. Only fictional demo data: no courier
 * is contacted. Safe to run again: orders that already have a parcel are skipped.
 */
class DemoShipmentSeeder extends Seeder
{
    /** Courier for each of ten orders in turn: about half Steadfast, three in ten Pathao, two in ten Carrybee. */
    private const COURIERS = ['steadfast', 'pathao', 'steadfast', 'carrybee', 'steadfast', 'pathao', 'steadfast', 'carrybee', 'pathao', 'steadfast'];

    public function run(): void
    {
        AppMode::assertDemo('Demo shipments');

        Order::query()->whereNotNull('shipped_at')->whereDoesntHave('shipments')->orderBy('id')
            ->chunkById(200, function ($orders) {
                foreach ($orders as $order) {
                    $status = match ($order->status->value) {
                        'delivered' => 'delivered',
                        'partial_delivered' => 'partial_delivered',
                        'returned', 'returning' => 'returned',
                        'cancelled' => 'cancelled',
                        'failed_delivery' => 'failed_attempt',
                        default => 'in_transit',
                    };

                    Shipment::query()->forceCreate([
                        'order_id' => $order->id,
                        'courier' => self::COURIERS[$order->id % count(self::COURIERS)],
                        'consignment_id' => 'DEMO-'.$order->id,
                        'tracking_code' => 'DEMO'.str_pad((string) $order->id, 8, '0', STR_PAD_LEFT),
                        'status' => $status,
                        'cod_amount' => $order->total,
                        'is_active' => true,
                        'booked_at' => $order->shipped_at,
                        'delivered_at' => in_array($status, ['delivered', 'partial_delivered'], true) ? $order->delivered_at : null,
                    ]);
                }
            });
    }
}
