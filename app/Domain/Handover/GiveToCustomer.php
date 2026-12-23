<?php

namespace App\Domain\Handover;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Payments\PaymentService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Give an order to a customer in the shop: what is still due is taken in cash, and the order is done, in one step. */
class GiveToCustomer
{
    public function __construct(private PaymentService $payments, private OrderStatusService $statuses) {}

    public function handle(Order $order, User $by): void
    {
        DB::transaction(function () use ($order, $by) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->isDelivery() || ! $order->canMoveTo(OrderStatus::Delivered)) {
                throw new InvalidArgumentException('Confirm the order first.');
            }
            $this->payments->recordCash($order, $by);
            $this->statuses->transition($order, OrderStatus::Delivered, $by);
        });
    }
}
