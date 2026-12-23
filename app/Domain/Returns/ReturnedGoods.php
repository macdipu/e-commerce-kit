<?php

namespace App\Domain\Returns;

use App\Domain\Access\AuditLogger;
use App\Domain\Credit\CustomerCredit;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderNote;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Orders\ReturnedUnits;
use App\Domain\Orders\SalesCounter;
use App\Domain\Orders\StockAllocator;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\PaymentService;
use App\Domain\Returns\Models\CustomerRequest;
use App\Domain\Returns\Models\OrderReturn;
use App\Domain\Returns\Models\OrderReturnItem;
use App\Domain\Support\Money;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Items of a delivered (or partly delivered) order that came back, all at once or in parts: after a customer's
 * request, or written down by staff. Good units go back into stock, damaged ones are recorded as a loss, and all of
 * them leave "Best selling". When nothing is left with the customer the order becomes Returned, except after an
 * exchange: the shop kept the money for other goods, so it is still a sale.
 */
class ReturnedGoods
{
    public const FROM = [OrderStatus::Delivered, OrderStatus::PartialDelivered];

    public function __construct(
        private StockAllocator $stock,
        private SalesCounter $sales,
        private PaymentService $payments,
        private OrderStatusService $statuses,
        private AuditLogger $audit,
    ) {}

    public static function possible(Order $order): bool
    {
        return ! $order->isCounterSale() && in_array($order->status, self::FROM, true);
    }

    /**
     * These units' share of what the goods were sold for, after discounts, without delivery and gift wrap (poisha). A suggestion:
     * staff decide what is given back.
     *
     * @param  array<int, int>  $units  order item id => units
     */
    public static function worth(Order $order, array $units): int
    {
        $goods = max(0, $order->total - $order->delivery_charge - $order->gift_charge);
        $worth = 0;
        foreach ($order->items as $item) {
            $n = min(max(0, (int) ($units[$item->id] ?? 0)), $item->quantity);
            if ($n > 0 && $order->subtotal > 0) {
                $worth += intdiv($item->line_total * $n * $goods, $item->quantity * $order->subtotal);
            }
        }

        return $worth;
    }

    /** Most that can still be given back by hand for this order (poisha). */
    public static function mostBack(Order $order): int
    {
        $refunded = (int) Refund::query()->whereHas('payment', fn ($q) => $q->where('order_id', $order->id))
            ->whereIn('status', ['refunded', 'manual', 'processing'])->sum('amount');
        $byHand = (int) OrderReturn::query()->where('order_id', $order->id)->whereNull('refund_id')->sum('amount');

        if ($order->onAccount()) {
            return $order->paid_amount; // what they still owe comes off the bill instead
        }

        return max(0, $order->total - $refunded - $byHand);
    }

    /**
     * @param  array<int|string, int|string>  $good  order item id => units back in good condition
     * @param  array<int|string, int|string>  $damaged  order item id => units back damaged
     * @param  int  $amount  money already given back by hand (poisha)
     *
     * @throws ReturnException
     */
    public function record(Order $order, array $good, array $damaged, int $amount, bool $exchange, ?string $note, User $by, ?CustomerRequest $request = null): OrderReturn
    {
        $clean = fn (array $list) => collect($list)->mapWithKeys(fn ($n, $id) => [(int) $id => max(0, (int) $n)])->filter()->all();
        $good = $clean($good);
        $damaged = $clean($damaged);
        $units = $good;
        foreach ($damaged as $id => $n) {
            $units[$id] = ($units[$id] ?? 0) + $n;
        }
        if ($units === []) {
            throw new ReturnException('Enter how many units came back.');
        }
        $note = trim((string) $note) ?: null;

        try {
            return DB::transaction(function () use ($order, $units, $damaged, $amount, $exchange, $note, $by, $request) {
                /** @var Order $locked */
                $locked = Order::query()->whereKey($order->id)->lockForUpdate()->with('items')->firstOrFail();
                if (! self::possible($locked)) {
                    throw new ReturnException('Items can come back only from a delivered or partly delivered order.');
                }
                if ($request) {
                    /** @var CustomerRequest $request */
                    $request = CustomerRequest::query()->whereKey($request->id)->where('order_id', $locked->id)->lockForUpdate()->firstOrFail();
                    if ($request->status !== 'approved' || $request->type === 'cancel') {
                        throw new ReturnException('This request is not waiting for goods.');
                    }
                }
                $left = ReturnedUnits::left($locked);
                foreach ($units as $id => $n) {
                    if ($n > ($left[$id] ?? 0)) {
                        throw new ReturnException('More is coming back than the customer has.');
                    }
                }
                if ($locked->onAccount() && ! $exchange) {
                    // Everything back: nothing left to pay, delivery included.
                    $all = array_sum($left) === array_sum($units);
                    $over = CustomerCredit::takeOff($locked, $all ? $locked->bill() : self::worth($locked, $units));
                    if ($amount > $over) {
                        throw new ReturnException('The price of these items comes off what the customer owes. You can give back at most '.Money::format($over).'.');
                    }
                }
                if ($amount < 0 || $amount > self::mostBack($locked)) {
                    throw new ReturnException('You can give back at most '.Money::format(self::mostBack($locked)).' for this order.');
                }

                $refund = $amount > 0 ? $this->recordMoney($locked, $amount, $by) : null;
                $return = (new OrderReturn)->forceFill([
                    'order_id' => $locked->id, 'customer_request_id' => $request?->id, 'user_id' => $by->id, 'refund_id' => $refund?->id,
                    'is_exchange' => $exchange, 'amount' => $amount, 'note' => $note,
                ]);
                $return->save();
                foreach ($units as $id => $n) {
                    (new OrderReturnItem)->forceFill(['order_return_id' => $return->id, 'order_item_id' => $id, 'quantity' => $n, 'damaged' => $damaged[$id] ?? 0])->save();
                }
                $this->stock->restoreItems($locked, $units, 'return');
                if ($damaged !== []) {
                    $this->stock->writeOffItems($locked, $damaged);
                }
                $this->sales->removeItems($locked, $units);

                $names = $locked->items->filter(fn (OrderItem $i) => isset($units[$i->id]))
                    ->map(fn (OrderItem $i) => $units[$i->id].' × '.$i->name.($i->variant_title ? ' ('.$i->variant_title.')' : '')
                        .(isset($damaged[$i->id]) ? ', '.$damaged[$i->id].' damaged' : ''))->implode('; ');
                $text = 'Came back'.($exchange ? ' for an exchange' : '').': '.$names.'.'.($amount > 0 ? ' '.Money::format($amount).' given back.' : '').($note ? ' '.$note : '');
                (new OrderNote)->forceFill(['order_id' => $locked->id, 'user_id' => $by->id, 'type' => 'note', 'body' => mb_substr($text, 0, 2000)])->save();
                $this->audit->log('order.items_returned', $locked, [], ['items' => $units, 'damaged' => $damaged, 'amount' => $amount, 'exchange' => $exchange]);
                $request?->forceFill(['status' => 'done'])->save();

                // Orders run by EcomDrive change status only there.
                if (array_sum(ReturnedUnits::left($locked)) === 0 && ! app(OrderSync::class)->manages($locked)
                    && OrderReturn::query()->where('order_id', $locked->id)->where('is_exchange', true)->doesntExist()) {
                    $allDamaged = ! OrderReturnItem::query()->whereRelation('orderItem', 'order_id', $locked->id)->whereColumn('damaged', '<', 'quantity')->exists();
                    $this->statuses->transition($locked, OrderStatus::Returned, $by, 'Everything of this order came back.', returnCondition: $allDamaged ? 'damaged' : 'restock');
                }

                return $return;
            }, attempts: 3);
        } catch (PaymentException $e) {
            throw new ReturnException($e->getMessage());
        }
    }

    /**
     * The money left by hand. It comes off a payment of the order when one is big enough; a cash order whose cash
     * was never recorded has none, and then only the return keeps the amount.
     *
     * @throws PaymentException
     */
    private function recordMoney(Order $order, int $amount, User $by): ?Refund
    {
        if ($order->onAccount()) {
            return $this->payments->refundAccount($order, $amount, 'Items came back', $by);
        }
        $payment = Payment::query()->with('refunds')->where('order_id', $order->id)->where('status', 'paid')->latest('id')->get()
            ->first(fn (Payment $p) => $p->amount - (int) $p->refunds->whereIn('status', ['refunded', 'manual', 'processing'])->sum('amount') >= $amount);

        return $payment ? $this->payments->refund($payment, $amount, 'Items came back', $by, manual: true) : null;
    }
}
