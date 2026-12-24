<?php

namespace App\Domain\Orders;

use App\Domain\Access\AuditLogger;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Promotions\CouponUsage;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The only way to change an order's status.
 *  - enforces the usual next steps (OrderStatus::transitions()); staff can
 *    pass $correction to fix a wrong status (it is only a record),
 *  - refuses counter sales: they come back at the counter, where the money leaves a cash drawer,
 *  - "Scheduled" needs a follow-up date (stored in follow_up_at),
 *  - "Returned" asks whether the goods are fine (back to stock) or damaged
 *    (logged as a loss, stock unchanged),
 *  - puts stock back on cancel/return (once), takes it again on re-open,
 *  - gives the coupon back when the order will never be sent, takes it again on re-open,
 *  - keeps the products' sold units ("Best selling") without cancelled/returned orders,
 *  - keeps customer delivery counters for fraud checks,
 *  - writes status history + audit log, fires OrderStatusChanged after commit.
 */
class OrderStatusService
{
    public function __construct(private StockAllocator $stock, private AuditLogger $audit, private CouponUsage $coupons, private SalesCounter $sales) {}

    /** @throws InvalidArgumentException|InsufficientStock */
    public const RETURN_CONDITIONS = ['restock', 'damaged'];

    public function transition(Order $order, OrderStatus $to, ?User $by = null, ?string $note = null, bool $correction = false, ?CarbonInterface $followUpAt = null, string $returnCondition = 'restock'): Order
    {
        if (! in_array($returnCondition, self::RETURN_CONDITIONS, true)) {
            throw new InvalidArgumentException('Choose whether the returned goods are fine or damaged.');
        }
        if ($to === OrderStatus::Scheduled && ! $followUpAt) {
            throw new InvalidArgumentException('Pick the date to follow up this order.');
        }

        [$updated, $from] = DB::transaction(function () use ($order, $to, $by, $note, $correction, $followUpAt, $returnCondition) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            $usual = $locked->canMoveTo($to);

            if ($from === $to && $to !== OrderStatus::Scheduled) {
                return [$locked, $from];
            }
            if ($from !== $to && $locked->isCounterSale()) {
                throw new InvalidArgumentException(Order::COUNTER_ONLY);
            }
            // Orders run by EcomDrive (or another order management system) move only by its updates.
            $sync = app(OrderSync::class);
            if (! OrderSync::$applying && $sync->manages($locked)) {
                throw new InvalidArgumentException($sync->lockedMessage());
            }
            if ($from !== $to && ! $correction && ! $usual) {
                throw new InvalidArgumentException("An order cannot go from “{$from->label()}” to “{$to->label()}”.");
            }

            // Coupon (before the stock: placing an order locks the coupon first too)
            $dead = fn (OrderStatus $s) => in_array($s->value, Order::NEVER_SENT, true);
            if ($dead($to) && ! $dead($from)) {
                $this->coupons->release($locked);
            } elseif ($dead($from) && ! $dead($to)) {
                $this->coupons->retake($locked);
            }

            // Stock
            if ($to->releasesStock() && ! $locked->stock_restored) {
                if ($to === OrderStatus::Returned && $returnCondition === 'damaged') {
                    $this->stock->writeOffReturn($locked);
                    $note = trim('Returned damaged: recorded as a loss, not added to stock. '.($note ?? ''));
                } else {
                    $this->stock->restore($locked, $to === OrderStatus::Returned ? 'return' : 'cancel');
                    if ($to === OrderStatus::Returned) {
                        $note = trim('Returned in good condition: added back to stock. '.($note ?? ''));
                    }
                }
                $locked->stock_restored = true;
                $locked->return_condition = $to === OrderStatus::Returned ? $returnCondition : null;
            } elseif (! $to->releasesStock() && $locked->stock_restored) {
                // Re-opening: take the stock again, unless it never came back (damaged return).
                if ($locked->return_condition !== 'damaged') {
                    $this->stock->deduct($locked, allowBelowZero: $locked->is_preorder);
                }
                $locked->stock_restored = false;
                $locked->return_condition = null;
            }

            if ($to->isVoid() !== $from->isVoid()) {
                $to->isVoid() ? $this->sales->remove($locked) : $this->sales->add($locked);
            }

            // Timestamps
            match ($to) {
                OrderStatus::Confirmed => $locked->confirmed_at ??= now(),
                OrderStatus::Shipped => $locked->shipped_at = now(),
                OrderStatus::Delivered => $locked->delivered_at = now(),
                OrderStatus::Cancelled => $locked->cancelled_at = now(),
                default => null,
            };

            $locked->follow_up_at = $to === OrderStatus::Scheduled ? Carbon::instance($followUpAt) : null;
            if ($to === OrderStatus::Scheduled) {
                $note = trim('Follow up on '.$followUpAt->format('d M Y, h:i A').'. '.($note ?? ''));
            }
            if ($correction && $from !== $to && ! $usual) {
                $note = trim('Status corrected. '.($note ?? ''));
            }

            $locked->status = $to;
            $locked->save();

            $this->updateCustomerCounters($locked, $from, $to);

            (new OrderStatusHistory)->forceFill([
                'order_id' => $locked->id,
                'from_status' => $from,
                'to_status' => $to,
                'user_id' => $by?->id,
                'note' => $note,
            ])->save();

            if ($by) {
                $this->audit->log('order.status_changed', $locked, ['status' => $from->value], ['status' => $to->value, 'note' => $note]);
            }

            return [$locked, $from];
        }, attempts: 3);

        if ($from !== $to) {
            OrderStatusChanged::dispatch($updated, $from, $to);
        }

        return $updated;
    }

    private function updateCustomerCounters(Order $order, OrderStatus $from, OrderStatus $to): void
    {
        $customer = Customer::query()->whereKey($order->customer_id)->lockForUpdate()->first();
        if (! $customer) {
            return;
        }

        $delta = fn (OrderStatus $s, int $sign) => match ($s) {
            OrderStatus::Delivered => ['delivered_count' => $sign, 'total_spent' => $sign * $order->total],
            OrderStatus::PartialDelivered => ['delivered_count' => $sign],
            OrderStatus::Cancelled, OrderStatus::Fraud => ['cancelled_count' => $sign],
            OrderStatus::Returned, OrderStatus::Returning, OrderStatus::FailedDelivery => ['returned_count' => $sign],
            default => [],
        };

        foreach ([$delta($from, -1), $delta($to, 1)] as $changes) {
            foreach ($changes as $column => $change) {
                $customer->{$column} = max(0, $customer->{$column} + $change);
            }
        }
        $customer->save();
    }
}
