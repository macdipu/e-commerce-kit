<?php

namespace App\Domain\OrderSync\Drivers;

use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\OrderSync\Contracts\OrderManagementSystem;
use App\Domain\OrderSync\Data\ChangePage;
use App\Domain\OrderSync\Data\PushResult;
use App\Domain\OrderSync\Data\RemoteUpdate;
use App\Domain\Settings\SettingsRepository;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

/**
 * Demo order management system: accepts everything without any network call, so a shop
 * in demo mode (and the tests) can try the whole flow. Its webhook takes the shared
 * secret in the "X-Mock-Secret" header and a body like {"order": 12, "status": "shipped"}.
 */
class MockOrderManagement implements OrderManagementSystem
{
    public function __construct(private SettingsRepository $settings) {}

    public function key(): string
    {
        return 'mock';
    }

    public function label(): string
    {
        return 'Demo order management';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function testConnection(): string
    {
        return 'Demo connection works (nothing is sent anywhere).';
    }

    public function pushOrder(Order $order): PushResult
    {
        return PushResult::sent('mock-'.$order->id, 'MOCK-'.$order->id, 'PROCESSING');
    }

    public function pushIncompleteCheckout(CheckoutSession $session): PushResult
    {
        return PushResult::sent('mock-checkout-'.$session->id, null, 'created');
    }

    public function verifyWebhook(Request $request): bool
    {
        $secret = (string) $this->settings->get('ecomdrive.webhook_secret', '');

        return $secret !== '' && hash_equals($secret, (string) $request->header('X-Mock-Secret', ''));
    }

    public function parseWebhook(Request $request): ?RemoteUpdate
    {
        $status = OrderStatus::tryFrom((string) $request->input('status'));
        if (! $status || ! is_numeric($request->input('order'))) {
            return null;
        }

        return new RemoteUpdate(
            deliveryId: (string) $request->input('delivery', uniqid('mock-', true)),
            sequence: is_numeric($request->input('sequence')) ? (int) $request->input('sequence') : null,
            externalOrderId: (int) $request->input('order'),
            remoteId: null, approvedId: null, approvedInvoice: null,
            remoteStatus: $status->value, remoteStatusLabel: $status->label(), status: $status,
        );
    }

    public function changes(CarbonInterface $since, ?string $cursor = null): ChangePage
    {
        return new ChangePage([], null, false);
    }
}
