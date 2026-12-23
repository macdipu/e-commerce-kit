<?php

namespace App\Domain\Counter;

use App\Domain\Access\AuditLogger;
use App\Domain\Branches\Branches;
use App\Domain\Counter\Models\CounterDrawer;
use App\Domain\Counter\Models\CounterReturn;
use App\Domain\Counter\Models\CounterReturnItem;
use App\Domain\Credit\CustomerCredit;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\Orders\SalesCounter;
use App\Domain\Orders\StockAllocator;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\PaymentService;
use App\Domain\Support\Money;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Goods brought back to the counter: all of a counter sale or part of it, in one visit or several.
 * The items go back into stock and out of "Best selling", and the money is given back by hand (a refund on
 * the sale's payment), out of the cashier's open drawer when it is cash. When nothing of the sale is left,
 * the sale becomes Returned, so it no longer counts as a sale.
 */
class CounterReturns
{
    public function __construct(
        private StockAllocator $stock,
        private SalesCounter $sales,
        private PaymentService $payments,
        private AuditLogger $audit,
    ) {}

    /**
     * Units of each line that can still come back.
     *
     * @return array<int, int> order item id => units
     */
    public static function returnable(Order $order): array
    {
        $back = CounterReturnItem::query()->whereIn('order_item_id', $order->items->pluck('id'))
            ->groupBy('order_item_id')->selectRaw('order_item_id, sum(quantity) as units')->pluck('units', 'order_item_id');

        return $order->items->mapWithKeys(fn (OrderItem $i) => [$i->id => max(0, $i->quantity - (int) ($back[$i->id] ?? 0))])->all();
    }

    /**
     * What to give back for these units (poisha): their share of what the buyer paid, so offers and discounts
     * are shared out too. Everything that is left gives back all the money that is left.
     *
     * @param  array<int, int>  $units  order item id => units
     */
    public static function refundFor(Order $order, array $units): int
    {
        // On account: the goods come off the bill first; only what was paid too much then goes back.
        if ($order->onAccount()) {
            return max(0, $order->paid_amount - max(0, $order->bill() - self::worth($order, $units)));
        }

        return min(self::worth($order, $units), $order->paid_amount);
    }

    /** @param  array<int, int>  $units */
    private static function worth(Order $order, array $units): int
    {
        $left = self::returnable($order);
        $all = collect($left)->every(fn (int $n, int $id) => ($units[$id] ?? 0) >= $n);
        if ($all) {
            return $order->onAccount() ? $order->bill() : $order->paid_amount;
        }
        $amount = 0;
        foreach ($order->items as $item) {
            $n = min((int) ($units[$item->id] ?? 0), $left[$item->id] ?? 0);
            if ($n > 0 && $item->quantity > 0 && $order->subtotal > 0) {
                $amount += intdiv($item->line_total * $n * $order->total, $item->quantity * $order->subtotal);
            }
        }

        return $amount;
    }

    /**
     * @param  array<int|string, int|string>  $units  order item id => units coming back
     *
     * @throws CounterException
     */
    public function handle(Order $order, array $units, string $method, string $reason, User $by): CounterReturn
    {
        if (! $order->isCounterSale()) {
            throw new CounterException('Only counter sales can be brought back at the counter.');
        }
        if (! isset(SellAtCounter::METHODS[$method])) {
            throw new CounterException('Choose how the money goes back.');
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            throw new CounterException('Write why the goods came back.');
        }
        $units = collect($units)->mapWithKeys(fn ($n, $id) => [(int) $id => max(0, (int) $n)])->filter()->all();
        if ($units === []) {
            throw new CounterException('Choose what comes back.');
        }

        try {
            return DB::transaction(function () use ($order, $units, $method, $reason, $by) {
                $drawer = CounterDrawer::query()->where('user_id', $by->id)->where('is_open', true)->lockForUpdate()->first()
                    ?? throw new CounterException('Open your cash drawer first.');
                /** @var Order $locked */
                $locked = Order::query()->whereKey($order->id)->lockForUpdate()->with('items')->firstOrFail();
                if ($locked->status !== OrderStatus::Delivered) {
                    throw new CounterException('This sale is '.strtolower($locked->status->label()).': nothing more can come back.');
                }
                $left = self::returnable($locked);
                foreach ($units as $id => $n) {
                    if (! isset($left[$id]) || $n > $left[$id]) {
                        throw new CounterException('More is coming back than was sold, or than is left of the sale.');
                    }
                }
                $amount = self::refundFor($locked, $units);

                $refund = null;
                if ($locked->onAccount()) {
                    CustomerCredit::takeOff($locked, self::worth($locked, $units));
                    $refund = $this->payments->refundAccount($locked, $amount, 'Returned at the counter: '.$reason, $by);
                } elseif ($amount > 0) {
                    $payment = Payment::query()->where('order_id', $locked->id)->where('gateway', Payment::COUNTER)->where('status', 'paid')->first()
                        ?? throw new CounterException('The payment of this sale was already given back.');
                    $refund = $this->payments->refund($payment, $amount, 'Returned at the counter: '.$reason, $by, manual: true);
                }

                $return = (new CounterReturn)->forceFill([
                    'order_id' => $locked->id, 'counter_drawer_id' => $drawer->id, 'user_id' => $by->id, 'refund_id' => $refund?->id,
                    'method' => $method, 'amount' => $amount, 'reason' => $reason,
                ]);
                $return->save();
                foreach ($units as $id => $n) {
                    (new CounterReturnItem)->forceFill(['counter_return_id' => $return->id, 'order_item_id' => $id, 'quantity' => $n])->save();
                }

                $this->stock->restoreItems($locked, $units, 'return', Branches::find($drawer->branch_id)); // they are on this shelf now
                $this->sales->removeItems($locked, $units);

                $names = $locked->items->filter(fn (OrderItem $i) => isset($units[$i->id]))
                    ->map(fn (OrderItem $i) => $units[$i->id].' × '.$i->name.($i->variant_title ? ' ('.$i->variant_title.')' : ''))->implode(', ');
                $everything = collect(self::returnable($locked))->sum() === 0;
                $note = 'Returned at the counter: '.$names.' — '.($locked->onAccount() ? 'taken off the customer\'s account'.($amount > 0 ? ', '.Money::format($amount).' given back' : '') : Money::format($amount).' given back by '.SellAtCounter::METHODS[$method]).'. '.$reason;
                if ($everything) {
                    $locked->forceFill(['status' => OrderStatus::Returned, 'stock_restored' => true, 'return_condition' => 'restock'])->save();
                    if ($locked->customer_id && ($customer = Customer::query()->whereKey($locked->customer_id)->lockForUpdate()->first())) {
                        $customer->delivered_count = max(0, $customer->delivered_count - 1);
                        $customer->returned_count++;
                        $customer->total_spent = max(0, $customer->total_spent - $locked->total);
                        $customer->save();
                    }
                }
                (new OrderStatusHistory)->forceFill([
                    'order_id' => $locked->id,
                    'from_status' => OrderStatus::Delivered,
                    'to_status' => $everything ? OrderStatus::Returned : OrderStatus::Delivered,
                    'user_id' => $by->id,
                    'note' => mb_substr($note, 0, 1000),
                ])->save();
                $this->audit->log('counter.returned', $locked, [], ['items' => $units, 'amount' => $amount, 'method' => $method]);

                return $return;
            }, attempts: 3);
        } catch (PaymentException $e) {
            throw new CounterException($e->getMessage());
        }
    }
}
