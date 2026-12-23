<?php

namespace App\Domain\Messaging\Listeners;

use App\Domain\Handover\Handover;
use App\Domain\Messaging\Jobs\SendOrderSms;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderPlaced;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Payments\Events\PaymentReceived;

/** Turns order events into queued customer SMS (sent after the DB commit). */
class QueueOrderSms
{
    public function handle(OrderPlaced|OrderStatusChanged|PaymentReceived $event): void
    {
        if ($event->order->isCounterSale() || $event->order->handover === Handover::TABLE) {
            return; // the buyer is in the shop, nothing to tell
        }
        [$orderId, $smsEvent] = match (true) {
            $event instanceof OrderPlaced => [$event->order->id, 'order_placed'],
            $event instanceof PaymentReceived => [$event->order->id, 'payment_received'],
            default => [$event->order->id, match ($event->to) {
                OrderStatus::Confirmed => 'order_confirmed',
                OrderStatus::Shipped => 'order_shipped',
                OrderStatus::ReadyToShip => $event->order->handover === Handover::PICKUP ? 'order_ready' : null,
                OrderStatus::Delivered => $event->order->isDelivery() ? 'order_delivered' : null, // the customer was at the shop
                OrderStatus::Cancelled => 'order_cancelled',
                default => null,
            }],
        };

        if ($smsEvent !== null) {
            SendOrderSms::dispatch($orderId, $smsEvent)->afterCommit();
        }
    }
}
