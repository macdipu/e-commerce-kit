<?php

namespace App\Domain\Payments;

use App\Domain\Access\AuditLogger;
use App\Domain\Fraud\RiskDecision;
use App\Domain\Handover\Handover;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\Orders\OrderStatusService;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Payments\Events\PaymentReceived;
use App\Domain\Payments\Events\RefundIssued;
use App\Domain\Payments\Gateways\Confirmation;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Support\Money;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Starts payments and processes gateway confirmations following
 * docs/research/payments.md §5.4:
 *   terminal? → done · lock attempt · server-to-server confirm ·
 *   exact amount/currency/transaction-id checks · conditional update ·
 *   order updated in the same transaction · events after commit.
 */
class PaymentService
{
    /** Statuses a gateway-confirmed payment may be recorded from (see Payment::REVIVABLE). */
    private const PAYABLE = [...Payment::OPEN, ...Payment::REVIVABLE];

    public function __construct(
        private PaymentManager $gateways,
        private OrderStatusService $orders,
        private AuditLogger $audit,
    ) {}

    /** What the customer must pay first: decided by the fraud check or pre-order, or the full amount. */
    public static function purposeFor(Order $order): string
    {
        // Sent online: nothing is left to collect at the door, so an advance would leave the customer without the goods.
        if ($order->handover === Handover::ONLINE) {
            return 'full';
        }
        // A pre-order paid by cash on delivery asks for its advance; with online payment chosen, all of it.
        if ($order->is_preorder && $order->advance_percent) {
            return $order->payment_method === 'cod' && $order->advance_percent < 100 ? 'preorder' : 'full';
        }
        $decision = RiskDecision::tryFrom((string) $order->risk_decision);

        return match ($decision) {
            RiskDecision::AdvanceDelivery => 'advance_delivery',
            RiskDecision::PartialPayment => 'partial',
            default => 'full',
        };
    }

    /** How much to collect online for an order and purpose (poisha). */
    public function amountFor(Order $order, string $purpose): int
    {
        $due = $order->amountDue();

        return match ($purpose) {
            'advance_delivery' => min($due, max($order->delivery_charge, 0)) ?: min($due, 10000),
            // Pre-order advance (50% or 100%), rounded up to a whole currency unit.
            'preorder' => min($due, (int) (ceil($order->total * max(1, min(100, (int) $order->advance_percent)) / 100 / 100) * 100)),
            'partial' => min($due, (int) (ceil($order->total * max(1, min(100, (int) settings('fraud.partial_payment_percent', 20))) / 100 / 100) * 100)),
            default => $due,
        };
    }

    /**
     * Create a payment attempt and ask the gateway for its payment page.
     *
     * @return array{payment: Payment, redirect: string|null}
     *
     * @throws PaymentException
     */
    public function start(Order $order, string $gatewayKey, string $purpose = 'full'): array
    {
        $gateway = $this->gateways->enabled()[$gatewayKey] ?? throw new PaymentException(__('This payment method is not available.'));
        $amount = $this->amountFor($order, $purpose);
        if ($amount <= 0 || ! $order->acceptsOnlinePayment()) {
            throw new PaymentException(__('Nothing to pay for this order.'));
        }

        $payment = (new Payment)->forceFill([
            'order_id' => $order->id,
            'gateway' => $gateway->key(),
            'purpose' => $purpose,
            'attempt_id' => 'EK'.$order->id.'T'.strtoupper(Str::random(10)),
            'amount' => $amount,
            'currency' => Money::currency(),
            'status' => 'initiated',
            'expires_at' => now()->addDay(),
        ]);
        $payment->save();

        $initiation = $gateway->initiate($payment, $order, route('payments.return', ['gateway' => $gateway->key(), 'attempt' => $payment->attempt_id]));
        $payment->forceFill(['gateway_payment_id' => $initiation->gatewayPaymentId, 'raw' => $initiation->raw ?: null])->save();

        return ['payment' => $payment, 'redirect' => $initiation->redirectUrl];
    }

    /**
     * Process a browser return, IPN or reconciliation for one attempt.
     * Safe to call many times for the same payment (idempotent).
     */
    public function process(Payment $payment, ?Request $request, string $kind): Payment
    {
        // A gateway's own notice may still turn an attempt closed as "not paid" into a paid one:
        // the money counts whenever the gateway confirms it, also after an early "failed" answer.
        $late = fn (Payment $p): bool => $kind !== 'reconcile' && $p->mayStillSucceed();
        if (! $payment->isOpen() && ! $late($payment)) {
            return $payment;
        }

        return Cache::lock('pay:'.$payment->id, 60)->block(20, function () use ($payment, $request, $kind, $late) {
            $payment->refresh();
            if (! $payment->isOpen() && ! $late($payment)) {
                return $payment;
            }

            $gateway = $this->gateways->driver($payment->gateway);
            $result = $kind === 'reconcile' || ! $request ? $gateway->query($payment) : $gateway->confirm($payment, $request);

            if (! $payment->isOpen()) {
                // Already closed as not paid: only a confirmed payment changes anything.
                return $result->status === Confirmation::PAID ? $this->paid($payment, $result) : $payment;
            }

            return match ($result->status) {
                Confirmation::PAID => $this->paid($payment, $result),
                Confirmation::FAILED, Confirmation::CANCELLED => $this->notPaid($payment, $result, $kind),
                Confirmation::PENDING => $this->mark($payment, 'pending', $result->message),
                default => $this->mark($payment, 'pending', $result->message ?? 'Waiting for the gateway'),
            };
        });
    }

    private function paid(Payment $payment, Confirmation $r): Payment
    {
        // Integrity checks against OUR record — never the browser's.
        $problems = [];
        if ($r->amount !== $payment->amount) {
            $problems[] = 'amount '.Money::format($r->amount).' ≠ expected '.Money::format($payment->amount);
        }
        if ($r->currency !== null && strtoupper($r->currency) !== $payment->currency) {
            $problems[] = 'currency '.$r->currency;
        }
        if ($r->merchantTranId !== null && $r->merchantTranId !== $payment->attempt_id) {
            $problems[] = 'transaction id mismatch';
        }
        if ($problems) {
            Log::warning('Payment needs review', ['payment' => $payment->id, 'problems' => $problems]);

            return $this->mark($payment, 'needs_review', 'Gateway reported '.implode(', ', $problems), $r->raw, self::PAYABLE);
        }

        try {
            DB::transaction(function () use ($payment, $r) {
                $affected = Payment::query()->whereKey($payment->id)->whereIn('status', self::PAYABLE)->update([
                    'status' => 'paid',
                    'gateway_trx_id' => $r->trxId,
                    'risk_flag' => $r->riskFlag,
                    'payer_account' => $r->payerAccount ? mb_substr($r->payerAccount, 0, 30) : null,
                    'raw' => json_encode($r->raw),
                    'verified_at' => now(),
                    'updated_at' => now(),
                ]);
                if ($affected === 1) {
                    $this->applyToOrder($payment->refresh(), $r->riskFlag);
                }
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            // The same gateway transaction was already used for another attempt: replay attempt.
            return $this->mark($payment, 'needs_review', 'Transaction id '.$r->trxId.' was already used by another payment', [], self::PAYABLE);
        }

        return $payment->refresh();
    }

    /** Add the money to the order (inside the payment transaction). */
    private function applyToOrder(Payment $payment, bool $riskFlag, ?User $by = null): void
    {
        $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
        $paid = $order->paid_amount + $payment->amount;
        $order->forceFill([
            'paid_amount' => $paid,
            'payment_status' => $paid >= $order->total ? 'paid' : 'partial',
        ])->save();

        // Money that has to go back: the order will never be sent, or more arrived than it costs
        // (two payment pages paid). It is recorded as received, and staff are told to refund it
        // (Order::refundDue(), the bell and the "money to give back" order list).
        $giveBack = match (true) {
            in_array($order->status->value, Order::NEVER_SENT, true) => ' — the order is '.strtolower($order->status->label()).': give this money back to the customer',
            $paid > $order->total => ' — '.Money::format($paid - $order->total).' more than the order total: give the extra back to the customer',
            default => '',
        };
        if ($giveBack !== '') {
            Log::warning('Payment received that must be refunded', ['order' => $order->order_number, 'payment' => $payment->id, 'refund_due' => $order->refundDue()]);
        }

        (new OrderStatusHistory)->forceFill([
            'order_id' => $order->id,
            'from_status' => $order->status,
            'to_status' => $order->status,
            'user_id' => $by?->id,
            'note' => 'Payment received: '.Money::format($payment->amount).' via '.$payment->gateway.($riskFlag ? ' (gateway flagged as high risk)' : '').$giveBack,
        ])->save();

        // Orders waiting for this payment continue to the normal confirmation queue
        // (pre-orders to the pre-order list), unless the payment needs a review.
        // (An order already run by EcomDrive keeps its status: EcomDrive moves it.)
        // Paid in full online: nothing left to confirm by phone, so the order is confirmed at once
        // (and then counts as a Purchase for Meta). An advance only moves it to the normal call queue.
        $managed = app(OrderSync::class)->manages($order);
        $clean = ! $riskFlag && $order->risk_decision !== 'manual_review';
        $paidInFull = $paid > 0 && $paid >= $order->total && ! $order->is_preorder;
        $waiting = in_array($order->status, [OrderStatus::PaymentPending, OrderStatus::OnHold], true) && ! $managed;
        // With an order management system (EcomDrive) connected, it decides the status instead.
        $unconfirmed = in_array($order->status, [OrderStatus::PaymentPending, OrderStatus::OnHold, OrderStatus::Pending, OrderStatus::NoAnswer], true)
            && ! app(OrderSync::class)->enabled();
        if ($paidInFull && $unconfirmed && $clean) {
            $this->orders->transition($order, OrderStatus::Confirmed, $by, 'Paid in full online: confirmed automatically', correction: true);
        } elseif ($waiting && $clean) {
            $this->orders->transition($order, $order->is_preorder ? OrderStatus::PreOrder : OrderStatus::Pending, $by, 'Advance payment received', correction: true);
        } elseif ($order->status === OrderStatus::PaymentPending) {
            $this->orders->transition($order, OrderStatus::OnHold, $by, 'Payment received but needs a review');
        }

        DB::afterCommit(fn () => PaymentReceived::dispatch($payment->fresh(), $order->fresh()));
    }

    private function notPaid(Payment $payment, Confirmation $r, string $kind): Payment
    {
        // A fresh attempt can look "failed" while the customer is still on the
        // gateway page; reconciliation waits 30 minutes before giving up.
        if ($kind === 'reconcile' && $payment->created_at->gt(now()->subMinutes(30))) {
            return $payment;
        }

        return $this->mark($payment, $r->status === Confirmation::CANCELLED ? 'cancelled' : 'failed', $r->message, $r->raw);
    }

    /** @param list<string> $from statuses the attempt may be in (open ones unless told otherwise) */
    private function mark(Payment $payment, string $status, ?string $note = null, array $raw = [], array $from = Payment::OPEN): Payment
    {
        Payment::query()->whereKey($payment->id)->whereIn('status', $from)->update(array_filter([
            'status' => $status,
            'note' => $note ? mb_substr($note, 0, 250) : null,
            'raw' => $raw ? json_encode($raw) : null,
            'updated_at' => now(),
        ], fn ($v) => $v !== null));

        return $payment->refresh();
    }

    // ---- Manual (Send Money) payments -------------------------------------

    /** Customer submits the transaction id of a Send Money payment. */
    public function submitManual(Payment $payment, string $trxId, string $sender): Payment
    {
        if (! $payment->isOpen() || $payment->gateway !== 'manual') {
            throw new PaymentException(__('This payment can no longer be changed.'));
        }
        $payment->forceFill([
            'status' => 'pending',
            'note' => 'Customer says paid — TrxID '.$trxId,
            'payer_account' => mb_substr($sender, 0, 30),
            'raw' => ['submitted_trx_id' => $trxId, 'submitted_at' => now()->toIso8601String()],
        ])->save();

        return $payment;
    }

    /** Staff checked their wallet statement and confirm the money arrived. */
    public function approveManual(Payment $payment, User $by, string $trxId): Payment
    {
        if (! $payment->isOpen() || $payment->gateway !== 'manual') {
            throw new PaymentException('Only waiting manual payments can be approved.');
        }

        try {
            DB::transaction(function () use ($payment, $by, $trxId) {
                $affected = Payment::query()->whereKey($payment->id)->whereIn('status', Payment::OPEN)->update([
                    'status' => 'paid', 'gateway_trx_id' => $trxId, 'reviewed_by' => $by->id, 'verified_at' => now(), 'updated_at' => now(),
                ]);
                if ($affected === 1) {
                    $this->applyToOrder($payment->refresh(), false, $by);
                }
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw new PaymentException('This transaction ID was already used for another payment.');
        }
        $this->audit->log('payment.manual_approved', $payment, [], ['trx_id' => $trxId, 'amount' => $payment->amount]);

        return $payment->refresh();
    }

    public function rejectManual(Payment $payment, User $by, string $reason): void
    {
        if (! $payment->isOpen() || $payment->gateway !== 'manual') {
            throw new PaymentException('Only waiting manual payments can be rejected.');
        }
        $this->mark($payment, 'failed', 'Rejected by staff: '.$reason);
        $payment->forceFill(['reviewed_by' => $by->id])->save();
        $this->audit->log('payment.manual_rejected', $payment, [], ['reason' => $reason]);
    }

    // ---- Cash collected by a courier --------------------------------------

    /**
     * Cash on delivery a courier paid out to the shop. Call it inside a transaction.
     * Unlike an online payment it changes no order status and sends no alerts: the sale was
     * counted when the order was placed, and one payout can hold hundreds of parcels.
     *
     * @param  string  $key  unique per payout and parcel, so the same cash is never recorded twice
     */
    public function recordCourierCash(Shipment $parcel, int $amount, string $key, string $courierName, ?string $reference, User $by): Payment
    {
        $order = Order::query()->whereKey($parcel->order_id)->lockForUpdate()->firstOrFail();
        $payment = (new Payment)->forceFill([
            'order_id' => $order->id,
            'gateway' => Payment::COURIER,
            'purpose' => 'cod',
            'attempt_id' => 'CC'.$parcel->id.'-'.Str::upper(Str::random(10)),
            'gateway_trx_id' => $key,
            'amount' => $amount,
            'status' => 'paid',
            'payer_account' => mb_substr($courierName, 0, 30),
            'note' => $reference ? 'Courier payout '.$reference : null,
            'reviewed_by' => $by->id,
            'verified_at' => now(),
        ]);
        $payment->save();

        $paid = $order->paid_amount + $amount;
        $order->forceFill(['paid_amount' => $paid, 'payment_status' => $paid >= $order->total ? 'paid' : 'partial'])->save();
        $this->moneyNote($order, $by, 'Cash received from '.$courierName.': '.Money::format($amount).($reference ? ' (payout '.$reference.')' : ''));

        return $payment;
    }

    /**
     * A courier payout was entered wrongly: take its cash off the order again. Call it inside a transaction.
     *
     * @throws PaymentException
     */
    public function voidCourierCash(Payment $payment, User $by): void
    {
        $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
        $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
        if ($payment->gateway !== Payment::COURIER || $payment->status !== 'paid' || $payment->refunds()->where('status', '!=', 'failed')->exists()) {
            throw new PaymentException('money of order '.$order->order_number.' was already given back to the customer, so this cannot be undone.');
        }
        // Without its key the payout can be corrected and confirmed again.
        $payment->forceFill(['status' => 'cancelled', 'gateway_trx_id' => null, 'note' => 'Courier payout undone'])->save();
        $paid = max(0, $order->paid_amount - $payment->amount);
        $order->forceFill(['paid_amount' => $paid, 'payment_status' => match (true) {
            $paid === 0 => 'unpaid', $paid >= $order->total => 'paid', default => 'partial',
        }])->save();
        $this->moneyNote($order, $by, 'Courier payout undone: '.Money::format($payment->amount).' taken off');
    }

    /**
     * Money the customer still had to pay, taken by hand when the order was handed over. Call it inside a
     * transaction. Null when nothing was left to pay (also when the button was pressed twice).
     */
    public function recordCash(Order $order, User $by): ?Payment
    {
        $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
        $due = $order->amountDue();
        if ($due <= 0) {
            return null;
        }
        $payment = (new Payment)->forceFill([
            'order_id' => $order->id, 'gateway' => Payment::CASH, 'purpose' => 'cash', 'attempt_id' => 'CS'.$order->id.'-'.Str::upper(Str::random(10)),
            'amount' => $due, 'status' => 'paid', 'reviewed_by' => $by->id, 'verified_at' => now(),
        ]);
        $payment->save();
        $order->forceFill(['paid_amount' => $order->paid_amount + $due, 'payment_status' => 'paid'])->save();
        $this->moneyNote($order, $by, 'Cash received: '.Money::format($due));

        return $payment;
    }

    private function moneyNote(Order $order, User $by, string $note): void
    {
        (new OrderStatusHistory)->forceFill(['order_id' => $order->id, 'from_status' => $order->status, 'to_status' => $order->status, 'user_id' => $by->id, 'note' => $note])->save();
    }

    // ---- Payments that need a review --------------------------------------

    /**
     * Staff looked in the gateway's own panel and record what really arrived (poisha) for a
     * payment whose amount or transaction id did not match. Can be done once per payment.
     *
     * @throws PaymentException
     */
    public function acceptReviewed(Payment $payment, int $received, User $by): Payment
    {
        if ($received < 1) {
            throw new PaymentException('Enter the amount that arrived.');
        }
        $asked = $payment->amount;

        DB::transaction(function () use ($payment, $received, $by) {
            $affected = Payment::query()->whereKey($payment->id)->where('status', 'needs_review')->update([
                'status' => 'paid', 'amount' => $received, 'reviewed_by' => $by->id, 'verified_at' => now(), 'updated_at' => now(),
            ]);
            if ($affected !== 1) {
                throw new PaymentException('This payment is not waiting for a review.');
            }
            $this->applyToOrder($payment->refresh(), false, $by);
        }, attempts: 3);
        $this->audit->log('payment.review_accepted', $payment, ['amount' => $asked], ['amount' => $received]);

        return $payment->refresh();
    }

    /** Staff looked in the gateway's own panel and found no money for this payment. */
    public function closeReviewed(Payment $payment, User $by): void
    {
        $affected = Payment::query()->whereKey($payment->id)->where('status', 'needs_review')->update([
            'status' => 'failed', 'reviewed_by' => $by->id, 'updated_at' => now(),
        ]);
        if ($affected !== 1) {
            throw new PaymentException('This payment is not waiting for a review.');
        }
        $this->audit->log('payment.review_closed', $payment, ['status' => 'needs_review'], ['status' => 'failed']);
    }

    // ---- Refunds ----------------------------------------------------------

    /** @throws PaymentException */
    public function refund(Payment $payment, int $amount, string $reason, User $by, bool $manual = false): Refund
    {
        // One refund at a time per payment, so two clicks cannot both pass the amount check.
        $lock = Cache::lock('refund:'.$payment->id, 120);
        if (! $lock->get()) {
            throw new PaymentException('Another refund for this payment is in progress. Try again in a moment.');
        }

        try {
            return $this->refundLocked($payment->refresh(), $amount, $reason, $by, $manual);
        } finally {
            $lock->release();
        }
    }

    /**
     * Money given back for an order on account, which may have been paid in several parts. Newest part first.
     *
     * @throws PaymentException
     */
    public function refundAccount(Order $order, int $amount, string $reason, User $by): ?Refund
    {
        $last = null;
        foreach ($order->payments()->where('status', 'paid')->latest('id')->get() as $payment) {
            $part = min($amount, $payment->amount - (int) $payment->refunds()->whereIn('status', ['refunded', 'manual', 'processing'])->sum('amount'));
            if ($part > 0) {
                $last = $this->refund($payment, $part, $reason, $by, manual: true);
                $amount -= $part;
            }
        }
        if ($amount > 0) {
            throw new PaymentException('More would be given back than the customer paid.');
        }

        return $last;
    }

    /** @throws PaymentException */
    private function refundLocked(Payment $payment, int $amount, string $reason, User $by, bool $manual): Refund
    {
        // Only a return at the counter (Counter\CounterReturns, always by hand) takes the money out of a cash drawer.
        if ($payment->gateway === Payment::COUNTER && ! $manual) {
            throw new PaymentException(Order::COUNTER_ONLY);
        }
        $already = (int) $payment->refunds()->whereIn('status', ['refunded', 'processing', 'manual'])->sum('amount');
        if ($payment->status !== 'paid' || $amount < 1 || $amount + $already > $payment->amount) {
            if ($payment->refunds()->where('status', 'processing')->exists()) {
                throw new PaymentException('An earlier refund is still unclear. Check it in the gateway\'s merchant panel and mark it as sent or not sent first.');
            }
            throw new PaymentException('The refund amount is not possible for this payment.');
        }

        $refundRef = 'RF'.$payment->id.strtoupper(Str::random(8));
        $refund = (new Refund)->forceFill(['payment_id' => $payment->id, 'refund_ref' => $refundRef, 'amount' => $amount, 'status' => 'processing', 'reason' => $reason, 'user_id' => $by->id]);
        $refund->save();

        // Cash from a courier or the counter is given back by hand: there is no gateway to ask.
        if ($manual || in_array($payment->gateway, [Payment::COURIER, Payment::COUNTER, Payment::CASH], true) || ! $this->gateways->driver($payment->gateway)->supportsRefund()) {
            $refund->forceFill(['status' => 'manual'])->save();
        } else {
            try {
                $result = $this->gateways->driver($payment->gateway)->refund($payment, $amount, $refundRef, $reason);
            } catch (PaymentException $e) {
                // Thrown only before anything was sent (e.g. the login failed): it can be tried again.
                $refund->forceFill(['status' => 'failed'])->save();
                $this->audit->log('payment.refund_failed', $payment, [], ['amount' => $amount, 'message' => $e->getMessage()]);
                throw $e;
            }
            $refund->forceFill(['status' => $result->status, 'gateway_refund_id' => $result->gatewayRefundId, 'raw' => $result->raw ?: null])->save();
            if ($result->status === 'failed') {
                $this->audit->log('payment.refund_failed', $payment, [], ['amount' => $amount, 'message' => $result->message]);
                throw new PaymentException('Refund failed: '.$result->message);
            }
            if ($result->status === 'processing') {
                // Nobody knows yet whether the money left: the order keeps its paid amount until
                // staff have looked it up (settleRefund). The amount stays reserved meanwhile.
                $this->audit->log('payment.refund_unclear', $payment, [], ['amount' => $amount, 'message' => $result->message]);

                return $refund;
            }
        }

        DB::transaction(function () use ($payment, $amount, $already) {
            $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            $paid = max(0, $order->paid_amount - $amount);
            $order->forceFill(['paid_amount' => $paid, 'payment_status' => self::statusAfterRefund($order, $paid)])->save();
            if ($order->onAccount()) {
                $order->setPaid($paid);
            }
            if ($already + $amount >= $payment->amount) {
                $payment->forceFill(['status' => 'refunded'])->save();
            }
        }, attempts: 3);
        $this->audit->log('payment.refunded', $payment, [], ['amount' => $amount, 'reason' => $reason, 'manual' => $refund->status === 'manual']);
        RefundIssued::dispatch($payment->order()->firstOrFail(), $amount, $refundRef);

        return $refund;
    }

    /**
     * Staff looked up an unclear ("processing") refund in the gateway's merchant panel.
     *
     * @throws PaymentException
     */
    public function settleRefund(Refund $refund, bool $sent, User $by): Refund
    {
        $lock = Cache::lock('refund:'.$refund->payment_id, 120);
        if (! $lock->get()) {
            throw new PaymentException('Another refund for this payment is in progress. Try again in a moment.');
        }

        try {
            [$order, $lowered] = DB::transaction(function () use ($refund, $sent) {
                $payment = Payment::query()->findOrFail($refund->payment_id);
                $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
                if ($refund->refresh()->status !== 'processing') {
                    throw new PaymentException('This refund is already settled.');
                }
                $refund->forceFill(['status' => $sent ? 'refunded' : 'failed'])->save();

                // Worked out from the payments and refunds, not by subtracting: refunds from before
                // 2026-12-22 were already taken off the order while they were still unclear.
                $settled = ['refunded', 'manual'];
                $received = (int) $order->payments()->whereIn('status', ['paid', 'refunded'])->sum('amount');
                $returned = (int) Refund::query()->whereIn('payment_id', $order->payments()->select('id'))->whereIn('status', $settled)->sum('amount');
                $before = $order->paid_amount;
                $paid = max(0, $received - $returned);
                $order->forceFill(['paid_amount' => $paid, 'payment_status' => self::statusAfterRefund($order, $paid)])->save();

                $full = (int) $payment->refunds()->whereIn('status', $settled)->sum('amount') >= $payment->amount;
                $payment->forceFill(['status' => $full ? 'refunded' : 'paid'])->save();

                return [$order, $paid < $before];
            });
        } finally {
            $lock->release();
        }

        $this->audit->log($sent ? 'payment.refunded' : 'payment.refund_failed', $refund->payment, [], ['amount' => $refund->amount, 'reason' => $refund->reason, 'checked_by_staff' => $by->id]);
        if ($sent && $lowered) {
            RefundIssued::dispatch($order, $refund->amount, $refund->refund_ref);
        }

        return $refund;
    }

    private static function statusAfterRefund(Order $order, int $paid): string
    {
        return match (true) {
            $paid === 0 => 'refunded',
            $paid >= $order->total => 'paid',
            default => 'partial',
        };
    }
}
