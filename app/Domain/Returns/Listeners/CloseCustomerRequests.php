<?php

namespace App\Domain\Returns\Listeners;

use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Returns\Models\CustomerRequest;

/**
 * Requests that settled themselves: the order was cancelled or came back another way (the status button, a courier,
 * EcomDrive), or it was delivered before anybody answered a cancel request.
 */
class CloseCustomerRequests
{
    public function handle(OrderStatusChanged $event): void
    {
        $open = CustomerRequest::query()->where('order_id', $event->order->id)->whereIn('status', CustomerRequest::OPEN);
        if ($event->to->isVoid()) {
            $open->update(['status' => 'done', 'updated_at' => now()]);
        } elseif (in_array($event->to->value, ['delivered', 'partial_delivered'], true)) {
            $open->where('type', 'cancel')->update(['status' => 'refused', 'updated_at' => now()]);
        }
    }
}
