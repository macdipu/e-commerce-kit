<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Payments\Gateways\ConfirmsWebhookAddress;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\PaymentManager;
use App\Domain\Payments\PaymentService;
use App\Http\Controllers\Controller;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Gateway browser returns and IPNs. These routes have no session or CSRF
 * (gateways POST cross-site), so nothing here depends on the visitor being
 * logged in: the attempt id is only a lookup key and the payment is always
 * confirmed server-to-server by PaymentService.
 */
class PaymentCallbackController extends Controller
{
    /** Notices kept per payment; a gateway sends a handful, only a flood sends more. */
    private const MAX_STORED = 50;

    private const SECRET_KEYS = ['store_passwd', 'signature_key', 'verify_sign', 'verify_key', 'app_secret', 'password', 'id_token'];

    /** Customer comes back from the gateway (GET for bKash, POST for SSLCommerz/aamarPay). */
    public function return(Request $request, string $gateway, string $attempt, PaymentService $payments): RedirectResponse
    {
        $payment = Payment::query()->where('gateway', $gateway)->where('attempt_id', $attempt)->with('order')->first();
        abort_unless($payment && $payment->order, 404);

        $this->record($payment, $gateway, 'return', $request);
        $payment = $payments->process($payment, $request, 'return');
        $order = $payment->order;

        // 303 → normal GET page where the customer's session works again.
        $target = $payment->status === 'paid'
            ? route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key])
            : route('orders.pay', ['order' => $order->order_number, 'key' => $order->tracking_key, 'result' => $payment->status]);

        return redirect()->to($target, 303);
    }

    /** Server-to-server notification. Always answers 200 so gateways stop retrying. */
    public function ipn(Request $request, string $gateway, PaymentManager $gateways, PaymentService $payments): JsonResponse
    {
        try {
            $driver = $gateways->driver($gateway);
        } catch (\Throwable) {
            abort(404);
        }

        // Amazon SNS (bKash) sends JSON labelled as plain text, which Laravel does not read by itself.
        if ($request->all() === [] && is_array($body = json_decode($request->getContent(), true))) {
            $request->merge($body);
        }
        if ($driver instanceof ConfirmsWebhookAddress && $driver->confirmWebhookAddress($request)) {
            return response()->json(['ok' => true]);
        }

        $ref = $driver->ipnReference($request);
        $payment = $ref ? Payment::query()->where('gateway', $gateway)
            ->where(fn ($q) => $q->when($ref['attempt_id'] ?? null, fn ($q, $v) => $q->where('attempt_id', $v))
                ->when($ref['gateway_payment_id'] ?? null, fn ($q, $v) => $q->orWhere('gateway_payment_id', $v)))
            ->first() : null;

        // The notice is stored once; a repeat is still checked with the gateway while the payment is
        // not settled, because the first delivery may have failed half-way (process() is idempotent).
        // A notice about a payment this shop never started is only noted in the log, not stored.
        if (! $payment) {
            Log::info('Payment notice for an unknown payment', ['gateway' => $gateway, 'ip' => $request->ip()]);

            return response()->json(['ok' => true]);
        }
        $new = $this->record($payment, $gateway, 'ipn', $request);
        $payments->process($payment, $request, 'ipn');

        return response()->json($new ? ['ok' => true] : ['ok' => true, 'duplicate' => true]);
    }

    /** Store the raw callback once (replay protection). Returns false for a duplicate. */
    private function record(Payment $payment, string $gateway, string $kind, Request $request): bool
    {
        if (DB::table('payment_events')->where('payment_id', $payment->id)->count() >= self::MAX_STORED) {
            return true;
        }
        $payload = Arr::except($request->all(), self::SECRET_KEYS);
        try {
            DB::table('payment_events')->insert([
                'payment_id' => $payment->id,
                'gateway' => $gateway,
                'kind' => $kind,
                'payload_hash' => hash('sha256', $gateway.$kind.json_encode($request->all())),
                'payload' => json_encode($payload),
                'ip' => $request->ip(),
                'created_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }
}
