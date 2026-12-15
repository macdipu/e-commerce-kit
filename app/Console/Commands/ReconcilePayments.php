<?php

namespace App\Console\Commands;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\PaymentService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Safety net for payments (docs/research/payments.md §5.4 step 10):
 *  1. ask the gateway about attempts still open after 10 minutes,
 *  2. expire attempts older than 24 hours,
 *  3. cancel orders that waited for an online payment for too long (stock returns),
 *     including pre-orders whose advance was never paid.
 */
#[Signature('hellosquare:reconcile-payments')]
#[Description('Re-check unfinished online payments and cancel long-unpaid orders.')]
class ReconcilePayments extends Command
{
    public function handle(PaymentService $payments, OrderStatusService $orders): int
    {
        $checked = 0;
        Payment::query()->whereIn('status', Payment::OPEN)->where('gateway', '!=', 'manual')
            ->where('created_at', '<', now()->subMinutes(10))->where('created_at', '>', now()->subDays(2))
            ->orderBy('updated_at')->limit(50)->get()
            ->each(function (Payment $p) use ($payments, &$checked) {
                try {
                    $payments->process($p, null, 'reconcile');
                    $checked++;
                } catch (Throwable $e) {
                    $this->components->warn('Payment '.$p->attempt_id.': '.$e->getMessage());
                }
            });

        $expired = Payment::query()->whereIn('status', Payment::OPEN)->where('gateway', '!=', 'manual')
            ->where('expires_at', '<', now())->update(['status' => 'expired', 'updated_at' => now()]);

        $hours = max(1, (int) settings('payments.unpaid_cancel_hours', 24));
        $cancelled = 0;
        Order::query()->whereIn('status', [OrderStatus::PaymentPending->value, OrderStatus::OnHold->value])->where('paid_amount', 0)
            ->where('placed_at', '<', now()->subHours($hours))
            // Orders that wait for an online payment, and pre-orders whose advance was never paid
            // (a pre-order's history note is worded differently, so it is matched by its own flag).
            ->where(fn ($w) => $w
                ->whereHas('history', fn ($q) => $q->where('note', 'like', '%waiting for online payment%'))
                ->orWhere(fn ($p) => $p->where('is_preorder', true)->where('status', OrderStatus::PaymentPending->value)))
            ->whereDoesntHave('payments', fn ($q) => $q->whereIn('status', ['initiated', 'pending', 'needs_review']))
            ->limit(50)->get()
            ->each(function (Order $order) use ($orders, &$cancelled) {
                $orders->transition($order, OrderStatus::Cancelled, null, 'Cancelled automatically: online payment not received in time');
                $cancelled++;
            });

        $this->components->info("Checked {$checked}, expired {$expired}, cancelled {$cancelled} unpaid order(s).");

        return self::SUCCESS;
    }
}
