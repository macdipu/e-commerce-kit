<?php

namespace App\Domain\Messaging\Listeners;

use App\Domain\Messaging\Jobs\SendTelegramAlert;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderPlaced;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Payments\Events\PaymentReceived;

/** Order events → queued Telegram alerts for the team (sent after the database commit). */
class QueueTelegramAlerts
{
    public function handle(OrderPlaced|OrderStatusChanged|PaymentReceived $event): void
    {
        if ($event->order->isCounterSale()) {
            return; // sold at the counter: the buyer was there, nothing to tell (Order::isCounterSale)
        }
        $alert = match (true) {
            $event instanceof OrderPlaced => 'order_placed',
            $event instanceof PaymentReceived => 'payment_received',
            default => match ($event->to) {
                OrderStatus::Cancelled => 'order_cancelled',
                OrderStatus::Returning, OrderStatus::FailedDelivery => 'order_returned',
                OrderStatus::Returned => $event->from === OrderStatus::Returning ? null : 'order_returned', // already alerted
                default => null,
            },
        };

        if ($alert !== null) {
            SendTelegramAlert::dispatch($event->order->id, $alert)->afterCommit();
        }
    }
}
