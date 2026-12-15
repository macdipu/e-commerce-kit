<?php

namespace App\Domain\Shipping\Couriers;

use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\Shipment;
use Illuminate\Http\Request;

/**
 * A courier integration. To add a courier: implement this interface, register
 * it in CourierManager::drivers(), add its settings fields. The core order
 * logic never needs to change (brief §11).
 *
 * Unsupported operations throw CourierException::unsupported().
 */
interface CourierProvider
{
    public function key(): string;

    public function label(): string;

    public function isConfigured(): bool;

    /** @return list<string> e.g. ['book', 'track', 'cancel', 'webhook', 'balance'] */
    public function capabilities(): array;

    /** Quick credentials check for the admin "Test connection" button. */
    public function testConnection(): string;

    /** @throws CourierException */
    public function book(Order $order): BookingResult;

    /** @throws CourierException */
    public function track(Shipment $shipment): TrackingUpdate;

    /** @throws CourierException */
    public function cancel(Shipment $shipment): void;

    /**
     * Parse an incoming webhook (already authenticated by the URL token).
     *
     * @return list<TrackingUpdate>
     */
    public function parseWebhook(Request $request): array;

    /** Extra courier-specific check of the incoming webhook (e.g. Steadfast bearer token). */
    public function verifyWebhook(Request $request): bool;

    /** Headers some couriers require in the webhook reply (Pathao handshake). @return array<string, string> */
    public function webhookResponseHeaders(): array;
}
