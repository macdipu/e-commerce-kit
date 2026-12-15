<?php

namespace App\Domain\OrderSync\Contracts;

use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Orders\Models\Order;
use App\Domain\OrderSync\Data\ChangePage;
use App\Domain\OrderSync\Data\PushResult;
use App\Domain\OrderSync\Data\RemoteUpdate;
use App\Domain\OrderSync\OrderSyncException;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

/**
 * An outside order management system (OMS) that receives the shop's orders and runs
 * confirmation, courier and accounting, e.g. EcomDrive (D-049).
 *
 * Push methods never throw for answers from the OMS: they return a PushResult that says
 * whether a retry can help. Network failures may throw and are treated as retryable.
 */
interface OrderManagementSystem
{
    /** Short machine name, e.g. "ecomdrive" or "mock". */
    public function key(): string;

    public function label(): string;

    /** Are the keys filled in well enough to send? */
    public function isConfigured(): bool;

    /**
     * Check the keys with a harmless read. Returns a short success message.
     *
     * @throws OrderSyncException
     */
    public function testConnection(): string;

    public function pushOrder(Order $order): PushResult;

    public function pushIncompleteCheckout(CheckoutSession $session): PushResult;

    /** Is this webhook request genuinely from the OMS (signature, freshness)? */
    public function verifyWebhook(Request $request): bool;

    /** The status update carried by a verified webhook, or null if it carries none. */
    public function parseWebhook(Request $request): ?RemoteUpdate;

    /**
     * Changes since a time or cursor, oldest first, to catch up after missed webhooks.
     *
     * @throws OrderSyncException
     */
    public function changes(CarbonInterface $since, ?string $cursor = null): ChangePage;
}
