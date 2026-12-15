<?php

namespace App\Domain\Shipping\Couriers;

use App\Domain\Orders\Models\Order;
use App\Domain\Settings\AppMode;
use App\Domain\Shipping\Enums\ShipmentStatus;
use App\Domain\Shipping\Models\Shipment;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Demo courier: books instantly and moves one step forward each time the
 * shipment is synced (pending → picked → in transit → out for delivery →
 * delivered). Refused in production mode.
 */
class MockCourier implements CourierProvider
{
    private const FLOW = [
        ShipmentStatus::Pending, ShipmentStatus::Picked, ShipmentStatus::InTransit,
        ShipmentStatus::OutForDelivery, ShipmentStatus::Delivered,
    ];

    public function key(): string
    {
        return 'mock';
    }

    public function label(): string
    {
        return 'Demo courier';
    }

    public function isConfigured(): bool
    {
        return AppMode::isDemo();
    }

    public function capabilities(): array
    {
        return ['book', 'track', 'cancel'];
    }

    public function testConnection(): string
    {
        return 'Demo courier is always available in demo mode.';
    }

    public function book(Order $order): BookingResult
    {
        AppMode::assertDemo('The demo courier');

        return new BookingResult('MOCK-'.strtoupper(Str::random(8)), 'T'.random_int(100000, 999999), ShipmentStatus::Pending, 'pending', 6000, ['demo' => true]);
    }

    public function track(Shipment $shipment): TrackingUpdate
    {
        AppMode::assertDemo('The demo courier');
        $index = array_search($shipment->status, self::FLOW, true);
        $next = $index === false ? ShipmentStatus::Pending : (self::FLOW[min($index + 1, count(self::FLOW) - 1)]);

        return new TrackingUpdate($shipment->consignment_id, $next, $next->value, now());
    }

    public function cancel(Shipment $shipment): void
    {
        if ($shipment->status !== ShipmentStatus::Pending) {
            throw new CourierException('The demo courier can only cancel parcels that are not picked up yet.');
        }
    }

    public function parseWebhook(Request $request): array
    {
        return [];
    }

    public function verifyWebhook(Request $request): bool
    {
        return false;
    }

    public function webhookResponseHeaders(): array
    {
        return [];
    }
}
