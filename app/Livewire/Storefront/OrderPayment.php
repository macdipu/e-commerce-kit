<?php

namespace App\Livewire\Storefront;

use App\Domain\Fraud\RiskDecision;
use App\Domain\Handover\Handover;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\PaymentManager;
use App\Domain\Payments\PaymentService;
use App\Domain\Support\Phone;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Pay for your order" page: start / retry an online payment, or send money
 * manually and submit the transaction ID. Access requires the order's secret key.
 */
class OrderPayment extends Component
{
    #[Locked]
    public int $orderId;

    public string $manualTrxId = '';

    public string $manualSender = '';

    public ?string $error = null;

    public bool $submitted = false;

    public function mount(string $orderNumber, string $secret): void
    {
        $order = Order::query()->where('order_number', $orderNumber)->first();
        abort_unless($order && $secret !== '' && hash_equals($order->tracking_key, $secret), 404);
        $this->orderId = $order->id;
    }

    private function order(): Order
    {
        return Order::query()->findOrFail($this->orderId);
    }

    /** What the customer must pay now: decided by the fraud check, or the full amount. */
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

    public function pay(string $gateway, PaymentService $payments): void
    {
        $this->error = null;
        if (RateLimiter::tooManyAttempts('pay-start:'.$this->orderId, 10)) {
            $this->error = __('Too many attempts. Please wait a minute and try again.');

            return;
        }
        RateLimiter::hit('pay-start:'.$this->orderId, 60);

        $order = $this->order();
        if (! $order->acceptsOnlinePayment()) {
            $this->error = __('This order does not need a payment.');

            return;
        }

        try {
            $result = $payments->start($order, $gateway, $order->paid_amount > 0 ? 'full' : self::purposeFor($order));
        } catch (PaymentException $e) {
            $this->error = $e->getMessage();

            return;
        }

        if ($result['redirect']) {
            $this->redirect($result['redirect']);
        }
    }

    public function submitManual(PaymentService $payments): void
    {
        $this->validate([
            'manualTrxId' => ['required', 'string', 'min:6', 'max:30', 'regex:/^[A-Za-z0-9]+$/'],
            'manualSender' => ['required', 'string', 'max:20', fn ($a, $v, $fail) => Phone::isValid((string) $v) ? null : $fail(__('Please enter a valid mobile number.'))],
        ], ['manualTrxId.regex' => __('Use only letters and numbers from the SMS.')],
            ['manualTrxId' => __('transaction ID'), 'manualSender' => __('sender number')]);

        if (RateLimiter::tooManyAttempts('pay-manual:'.$this->orderId, 5)) {
            $this->error = __('Too many attempts. Please wait a minute and try again.');

            return;
        }
        RateLimiter::hit('pay-manual:'.$this->orderId, 600);

        $order = $this->order();
        try {
            $payment = Payment::query()->where('order_id', $order->id)->where('gateway', 'manual')->whereIn('status', Payment::OPEN)->first()
                ?? $payments->start($order, 'manual', $order->paid_amount > 0 ? 'full' : self::purposeFor($order))['payment'];
            $payments->submitManual($payment, strtoupper($this->manualTrxId), $this->manualSender);
        } catch (PaymentException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->submitted = true;
    }

    public function render(): View
    {
        $gateways = app(PaymentManager::class);
        $order = $this->order()->load('items');
        $purpose = $order->paid_amount > 0 ? 'full' : self::purposeFor($order);
        $enabled = $gateways->enabled();

        return view('livewire.storefront.order-payment', [
            'order' => $order,
            'payments' => Payment::query()->where('order_id', $order->id)->latest('id')->get(),
            'toPay' => app(PaymentService::class)->amountFor($order, $purpose),
            'purpose' => $purpose,
            'gateways' => array_filter($enabled, fn ($g) => $g->isRedirect()),
            'manual' => isset($enabled['manual']),
            'manualAccounts' => (string) settings('payments.manual_accounts', ''),
            'result' => request()->query('result'),
        ]);
    }
}
