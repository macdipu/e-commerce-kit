<?php

namespace App\Domain\Payments\Gateways;

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\Payment;
use App\Domain\Settings\AppMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Demo payment gateway: a local page with "Pay" and "Fail" buttons. The
 * button choice is stored server-side (like a real gateway's records), so
 * confirm() still never trusts the browser. Refused in production mode.
 */
class MockGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'mock';
    }

    public function label(): string
    {
        return 'Demo online payment';
    }

    public function isConfigured(): bool
    {
        return AppMode::isDemo();
    }

    public function currencies(): array
    {
        return [];
    }

    public function isRedirect(): bool
    {
        return true;
    }

    public function supportsRefund(): bool
    {
        return true;
    }

    public function initiate(Payment $payment, Order $order, string $returnUrl): Initiation
    {
        AppMode::assertDemo('The demo payment gateway');
        Cache::put('mock-pay:'.$payment->attempt_id, ['return' => $returnUrl, 'result' => null], now()->addDay());

        return new Initiation(route('payments.mock', $payment->attempt_id), 'MOCK-'.$payment->attempt_id);
    }

    /** Called by the demo payment page when the customer clicks Pay / Fail. */
    public static function decide(string $attemptId, bool $pay): ?string
    {
        $state = Cache::get('mock-pay:'.$attemptId);
        if (! is_array($state)) {
            return null;
        }
        $state['result'] = $pay ? 'paid' : 'failed';
        Cache::put('mock-pay:'.$attemptId, $state, now()->addDay());

        return $state['return'];
    }

    public function confirm(Payment $payment, Request $request): Confirmation
    {
        return $this->query($payment);
    }

    public function query(Payment $payment): Confirmation
    {
        AppMode::assertDemo('The demo payment gateway');
        $result = Cache::get('mock-pay:'.$payment->attempt_id)['result'] ?? null;

        return match ($result) {
            'paid' => new Confirmation(Confirmation::PAID, $payment->amount, $payment->currency, $payment->attempt_id, 'MOCKTRX'.$payment->id, raw: ['demo' => true]),
            'failed' => new Confirmation(Confirmation::FAILED, raw: ['demo' => true]),
            default => new Confirmation(Confirmation::PENDING, raw: ['demo' => true]),
        };
    }

    public function ipnReference(Request $request): ?array
    {
        return null;
    }

    public function refund(Payment $payment, int $amount, string $refundRef, string $reason): RefundResult
    {
        return new RefundResult('refunded', 'MOCKREF-'.$refundRef);
    }
}
