<?php

namespace App\Domain\Riders;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Payments\PaymentService;
use App\Domain\Riders\Models\RiderCash;
use App\Domain\Shipping\Models\Shipment;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Orders brought by the shop's own delivery staff instead of a courier: give an order to someone, picked up,
 * delivered (with the cash they took) or could not deliver, and the cash handed in. The only writer of
 * orders.rider_id and rider_cash. Problems are InvalidArgumentException with a text for staff.
 */
class Deliveries
{
    /** An order can be given to someone, or to someone else, in these. */
    public const OPEN = [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::ReadyToShip, OrderStatus::FailedDelivery];

    public function __construct(private OrderStatusService $statuses, private PaymentService $payments, private AuditLogger $audit) {}

    /** @return Collection<int, User> staff who may deliver */
    public static function riders(): Collection
    {
        return User::query()->permission(P::DeliverOrders->value)->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $u) => $u->maySignIn())->values();
    }

    /** Null takes the order back. */
    public function assign(Order $order, ?User $rider): void
    {
        DB::transaction(function () use ($order, $rider) {
            $order = self::lock($order);
            if (! $order->isDelivery()) {
                throw new InvalidArgumentException('The customer gets this order in the shop. No delivery is needed.');
            }
            if (app(OrderSync::class)->manages($order)) {
                throw new InvalidArgumentException(app(OrderSync::class)->lockedMessage());
            }
            if (! in_array($order->status, self::OPEN, true)) {
                throw new InvalidArgumentException('Only confirmed orders that are not on the way can be given to delivery staff.');
            }
            if (Shipment::query()->where('order_id', $order->id)->where('is_active', true)->exists()) {
                throw new InvalidArgumentException('This order already has a parcel booked with a courier. Cancel that first.');
            }
            if ($rider && (! $rider->maySignIn() || ! $rider->can(P::DeliverOrders->value))) {
                throw new InvalidArgumentException($rider->name.' cannot deliver orders.');
            }
            $old = $order->rider_id;
            $order->forceFill(['rider_id' => $rider?->id])->save();
            $this->audit->log('order.rider_changed', $order, ['rider_id' => $old], ['rider_id' => $rider?->id]);
        });
    }

    public function pickUp(Order $order, User $rider): void
    {
        DB::transaction(function () use ($order, $rider) {
            $order = $this->own($order, $rider);
            if (in_array($order->status, [OrderStatus::Confirmed, OrderStatus::Processing], true)) {
                $order = $this->statuses->transition($order, OrderStatus::ReadyToShip, $rider);
            }
            $this->statuses->transition($order, OrderStatus::Shipped, $rider, 'Picked up by '.$rider->name);
        });
    }

    /** @param  int  $seen  what the page told them to take (poisha): when the order changed since, they must look again */
    public function deliver(Order $order, User $rider, int $seen): void
    {
        DB::transaction(function () use ($order, $rider, $seen) {
            $order = $this->own($order, $rider);
            if ($order->status !== OrderStatus::Shipped) {
                throw new InvalidArgumentException('Press “Picked up” first.');
            }
            if ($order->amountDue() !== $seen) {
                throw new InvalidArgumentException('The amount to take has changed. Look at it again.');
            }
            if ($payment = $this->payments->recordCash($order, $rider)) {
                RiderCash::query()->create(['rider_id' => $rider->id, 'kind' => RiderCash::TAKEN, 'amount' => $payment->amount, 'order_id' => $order->id, 'user_id' => $rider->id]);
            }
            $this->statuses->transition($order, OrderStatus::Delivered, $rider);
        });
    }

    public function couldNotDeliver(Order $order, User $rider, string $why): void
    {
        DB::transaction(function () use ($order, $rider, $why) {
            $order = $this->own($order, $rider);
            if ($order->status !== OrderStatus::Shipped) {
                throw new InvalidArgumentException('Press “Picked up” first.');
            }
            $this->statuses->transition($order, OrderStatus::FailedDelivery, $rider, $why);
        });
    }

    /** Cash this person has and must hand in (poisha). */
    public static function held(int $riderId): int
    {
        return (int) RiderCash::query()->where('rider_id', $riderId)->selectRaw('coalesce(sum(case when kind = ? then amount else -cast(amount as signed) end), 0) as held', [RiderCash::TAKEN])->value('held');
    }

    /** The shop got cash from a delivery person. */
    public function handIn(User $rider, int $amount, User $by): void
    {
        DB::transaction(function () use ($rider, $amount, $by) {
            User::query()->whereKey($rider->id)->lockForUpdate()->firstOrFail(); // two people cannot take the same cash in
            if ($amount < 1 || $amount > self::held($rider->id)) {
                throw new InvalidArgumentException('The amount cannot be more than what they hold.');
            }
            $row = RiderCash::query()->create(['rider_id' => $rider->id, 'kind' => RiderCash::HANDED_IN, 'amount' => $amount, 'user_id' => $by->id]);
            $this->audit->log('rider.cash_handed_in', $row, [], ['rider_id' => $rider->id, 'amount' => $amount]);
        });
    }

    private function own(Order $order, User $rider): Order
    {
        $order = self::lock($order);
        if ($order->rider_id !== $rider->id) {
            throw new InvalidArgumentException('This order is no longer yours to deliver.');
        }

        return $order;
    }

    private static function lock(Order $order): Order
    {
        return Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
    }
}
