<?php

namespace App\Domain\OrderSync\Listeners;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderPlaced;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Payments\Events\PaymentReceived;

/**
 * Sends new orders to the order management system: right away for COD orders,
 * and once paid for online-payment orders. Does nothing when it is not connected.
 */
class QueueOrderSync
{
    public function __construct(private OrderSync $sync) {}

    public function handle(OrderPlaced|OrderStatusChanged|PaymentReceived $event): void
    {
        if ($event->order->isCounterSale()) {
            return; // handed over at the counter: nothing for the order management system to send
        }
        if ($event instanceof OrderStatusChanged && $event->from !== OrderStatus::PaymentPending) {
            return; // later status changes come from the order management system itself
        }

        $this->sync->queueOrder($event->order->fresh() ?? $event->order);
    }
}
