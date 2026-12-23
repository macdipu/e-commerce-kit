<?php

namespace App\Domain\Tracking\Listeners;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderPlaced;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Payments\Events\PaymentReceived;
use App\Domain\Payments\Events\RefundIssued;
use App\Domain\Tracking\PurchaseRules;
use App\Domain\Tracking\ServerTracker;

/**
 * When to report a Purchase (brief §7):
 *  - never for incomplete checkouts (they don't raise these events at all),
 *  - cash on delivery: when the order is placed (or confirmed — setting),
 *  - prepaid / advance: only after the payment is verified.
 * The shared event id ("purchase.{order}") prevents double counting.
 */
class TrackConversions
{
    public function __construct(private ServerTracker $tracker) {}

    public function handle(OrderPlaced|OrderStatusChanged|PaymentReceived|RefundIssued $event): void
    {
        if ($event->order->isCounterSale()) {
            return; // no shopper browser and no ad click: a counter sale is not an online purchase
        }
        match (true) {
            $event instanceof RefundIssued => $this->tracker->refund($event->order, $event->amount, $event->refundRef),
            $event instanceof OrderStatusChanged => $event->to === OrderStatus::Confirmed && PurchaseRules::trigger() === 'confirmed' && PurchaseRules::qualifies($event->order->fresh())
                ? $this->tracker->purchase($event->order->fresh()) : null,
            default => PurchaseRules::qualifies($event->order->fresh()) ? $this->tracker->purchase($event->order->fresh()) : null,
        };
    }
}
