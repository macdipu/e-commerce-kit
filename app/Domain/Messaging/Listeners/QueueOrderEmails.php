<?php

namespace App\Domain\Messaging\Listeners;

use App\Domain\Handover\Handover;
use App\Domain\Messaging\Jobs\SendOrderEmail;
use App\Domain\Messaging\OrderEmails;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderPlaced;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Returns\Events\CustomerRequestAnswered;

/** Order events → queued customer e-mails (after the database commit). */
class QueueOrderEmails
{
    public function handle(OrderPlaced|OrderStatusChanged|CustomerRequestAnswered $event): void
    {
        if ($event instanceof CustomerRequestAnswered) {
            if (OrderEmails::isEnabled('request_answered')) {
                SendOrderEmail::dispatch($event->request->order_id, 'request_answered', $event->request->id, $event->request->status)->afterCommit();
            }

            return;
        }
        if ($event->order->isCounterSale() || blank($event->order->customer_email)) {
            return;
        }
        $mail = $event instanceof OrderPlaced ? 'order_placed' : match ($event->to) {
            OrderStatus::Shipped => 'order_shipped',
            OrderStatus::ReadyToShip => $event->order->handover === Handover::PICKUP ? 'order_ready' : null,
            OrderStatus::Delivered => $event->order->isDelivery() ? 'order_delivered' : null, // the customer was at the shop
            OrderStatus::Cancelled => 'order_cancelled',
            default => null,
        };
        if ($mail !== null && OrderEmails::isEnabled($mail)) {
            SendOrderEmail::dispatch($event->order->id, $mail)->afterCommit();
        }
    }
}
