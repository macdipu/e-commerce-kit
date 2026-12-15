<?php

namespace App\Domain\Fraud\Listeners;

use App\Domain\Access\AuditLogger;
use App\Domain\Fraud\Models\BlocklistEntry;
use App\Domain\Fraud\RiskEngine;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;
use App\Domain\Support\Phone;

/**
 * Settings → Fraud rules → "Block numbers with N or more returned orders".
 * When an order comes back (Returned), the phone's returned orders are counted; at the limit
 * the number goes on the blocklist, so its next orders wait for manual review (they are never
 * rejected outright). Off when the limit is 0. A number already on the list is left alone,
 * so staff who removed it by hand are not overruled until it is returned again.
 */
class AutoBlockReturners
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(OrderStatusChanged $event): void
    {
        $limit = (int) RiskEngine::setting('auto_block_returns');
        if ($limit < 1 || $event->to !== OrderStatus::Returned) {
            return;
        }
        $phone = Phone::normalize((string) $event->order->shipping_phone);
        if (! $phone) {
            return;
        }

        $returned = Order::query()->where('shipping_phone', $phone)->where('status', OrderStatus::Returned)->count();
        if ($returned < $limit) {
            return;
        }
        $exists = BlocklistEntry::query()->where('type', 'phone')->where('value', $phone)->exists();
        if ($exists) {
            return;
        }

        $entry = BlocklistEntry::query()->create([
            'type' => 'phone',
            'value' => $phone,
            'reason' => "Auto: {$returned} returned orders",
        ]);
        $this->audit->log('blocklist.auto_added', $entry, [], ['value' => $phone, 'returned' => $returned, 'order_id' => $event->order->id]);
    }
}
