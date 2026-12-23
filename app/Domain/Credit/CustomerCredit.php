<?php

namespace App\Domain\Credit;

use App\Domain\Access\AuditLogger;
use App\Domain\Credit\Models\CustomerPayment;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\Payment;
use App\Domain\ShopTypes\Modules;
use App\Domain\Support\Money;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Buying on account: approved customers take goods now and pay later, up to a limit. An order with payment method
 * "account" asks nothing when it is handed over (Order::amountDue() is 0); what is left of it is Order::owed().
 */
class CustomerCredit
{
    public const METHODS = ['cash' => 'Cash', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'bank' => 'Bank or cheque', 'card' => 'Card'];

    public function __construct(private AuditLogger $audit) {}

    /** What is owed on one order row, in SQL. Adding first, so nothing goes below zero. */
    public const OWED_SQL = 'GREATEST(orders.total, orders.owed_off + orders.paid_amount) - orders.owed_off - orders.paid_amount';

    /** @return Builder<Order> orders on account with something left to pay */
    public static function open(): Builder
    {
        return Order::query()->where('orders.payment_method', Order::ACCOUNT)->whereNotIn('orders.status', OrderStatus::voidValues())
            ->whereRaw('orders.total > orders.owed_off + orders.paid_amount');
    }

    public static function owed(Customer $customer): int
    {
        return (int) self::open()->where('customer_id', $customer->id)->toBase()->sum(DB::raw(self::OWED_SQL));
    }

    public static function may(?Customer $customer): bool
    {
        return $customer?->credit_limit !== null && ! $customer->is_blocked && Modules::on('due');
    }

    /** Call with the customer row locked, so two orders at once cannot pass the limit together. */
    public static function check(?Customer $customer, int $amount): void
    {
        if (! self::may($customer)) {
            throw new InvalidArgumentException(__('This customer cannot buy on account.'));
        }
        $left = max(0, $customer->credit_limit - self::owed($customer));
        if ($amount > $left) {
            throw new InvalidArgumentException(__('This order is more than what is left on the account (:amount).', ['amount' => Money::format($left)]));
        }
    }

    /**
     * Money came in: it pays the oldest orders first.
     *
     * @throws InvalidArgumentException with a text for staff
     */
    public function take(Customer $customer, int $amount, string $method, ?string $reference, User $by): CustomerPayment
    {
        if (! isset(self::METHODS[$method])) {
            throw new InvalidArgumentException('Choose how the customer paid.');
        }

        return DB::transaction(function () use ($customer, $amount, $method, $reference, $by) {
            $customer = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $orders = self::open()->where('customer_id', $customer->id)->orderBy('placed_at')->orderBy('id')->lockForUpdate()->get();
            $owed = (int) $orders->sum(fn (Order $o) => $o->owed());
            if ($amount < 1 || $amount > $owed) {
                throw new InvalidArgumentException($owed === 0 ? 'This customer owes nothing.' : 'Enter an amount up to '.Money::format($owed).', which is all they owe.');
            }
            $payment = (new CustomerPayment)->forceFill([
                'customer_id' => $customer->id, 'amount' => $amount, 'method' => $method, 'user_id' => $by->id,
                'reference' => trim((string) $reference) !== '' ? mb_substr(trim((string) $reference), 0, 100) : null,
            ]);
            $payment->save();
            foreach ($orders as $order) {
                $part = min($amount, $order->owed());
                if ($part < 1) {
                    break;
                }
                (new Payment)->forceFill([
                    'order_id' => $order->id, 'gateway' => Payment::CASH, 'purpose' => 'account', 'attempt_id' => 'AC'.$order->id.'-'.Str::upper(Str::random(10)),
                    'gateway_trx_id' => $payment->key($order->id), 'amount' => $part, 'status' => 'paid', 'payer_account' => self::METHODS[$method],
                    'note' => $payment->reference, 'reviewed_by' => $by->id, 'verified_at' => now(),
                ])->save();
                $order->setPaid($order->paid_amount + $part);
                $amount -= $part;
            }
            $this->audit->log('customer.account_payment', $customer, [], ['amount' => $payment->amount, 'method' => $method]);

            return $payment;
        }, attempts: 3);
    }

    /** A payment was entered by mistake: take it off its orders again. */
    public function undo(CustomerPayment $payment, User $by): void
    {
        DB::transaction(function () use ($payment, $by) {
            $customer = Customer::query()->whereKey($payment->customer_id)->lockForUpdate()->firstOrFail();
            $payment = CustomerPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->undone_at) {
                return;
            }
            $rows = Payment::query()->where('gateway', Payment::CASH)->where('purpose', 'account')->where('gateway_trx_id', 'like', 'AC'.$payment->id.'-%')->orderBy('order_id')->lockForUpdate()->get();
            foreach ($rows as $row) {
                if ($row->status !== 'paid' || $row->refunds()->where('status', '!=', 'failed')->exists()) {
                    throw new InvalidArgumentException('Part of this money was already given back, so it cannot be undone.');
                }
                $order = Order::query()->whereKey($row->order_id)->lockForUpdate()->firstOrFail();
                $row->forceFill(['status' => 'cancelled', 'gateway_trx_id' => null, 'note' => 'Payment undone by '.$by->name])->save();
                $order->setPaid(max(0, $order->paid_amount - $row->amount));
            }
            $payment->forceFill(['undone_at' => now()])->save();
            $this->audit->log('customer.account_payment_undone', $customer, [], ['amount' => $payment->amount]);
        }, attempts: 3);
    }

    /**
     * Goods of an order on account came back: their price comes off the bill. Call it inside a transaction, on the
     * locked order. Answers what was paid too much now and goes back to the customer.
     */
    public static function takeOff(Order $order, int $worth): int
    {
        $order->forceFill(['owed_off' => min($order->total, $order->owed_off + max(0, $worth))])->save();
        $order->setPaid($order->paid_amount);

        return max(0, $order->paid_amount - $order->bill());
    }
}
