<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Cart\CartService;
use App\Domain\Cart\OrderAgain;
use App\Domain\CustomerApi\ApiRefusal;
use App\Domain\CustomerApi\Present;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Fraud\OtpException;
use App\Domain\Fraud\OtpService;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\PaymentService;
use App\Domain\Returns\CustomerRequests;
use App\Domain\Returns\ReturnException;
use App\Domain\Support\Phone;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Orders after they are placed. An order opens for its own signed-in customer, or with its secret key
 * (X-Order-Key), like the link on the website's thank-you page. Anyone else gets "not found".
 */
class OrderController extends Controller
{
    public function __construct(private CustomerAccounts $accounts, private PaymentService $payments) {}

    public function index(): JsonResponse
    {
        $page = Order::query()->where('customer_id', $this->accounts->current()?->id)->latest('placed_at')->latest('id')->paginate(10);

        return response()->json(['orders' => collect($page->items())->map(Present::orderRow(...))->all(), 'paging' => Present::paging($page)]);
    }

    public function show(Request $request, string $number): JsonResponse
    {
        return $this->answer($this->find($request, $number));
    }

    /** Order number and mobile number, for a guest. With the owner's "SMS code to track" setting also a code. */
    public function track(Request $request, OtpService $otp): JsonResponse
    {
        $in = $request->validate(['order_number' => ['required', 'string', 'max:30'], 'phone' => ['required', 'string', 'max:20'], 'code' => ['nullable', 'digits:6']],
            attributes: ['order_number' => __('order number'), 'phone' => __('mobile number'), 'code' => __('code')]);
        $number = strtoupper(trim($in['order_number']));
        // The website's own counters (App\Livewire\Storefront\TrackOrder).
        $keys = ['track-ip:'.$request->ip() => 15, 'track-order:'.$number => 5];
        foreach ($keys as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw new ApiRefusal(429, 'too_many_attempts', __('Too many tries. Please wait a few minutes and try again.'));
            }
        }
        $phone = Phone::normalize($in['phone']);
        $order = $phone ? Order::query()->where('order_number', $number)->where('shipping_phone', $phone)->first() : null;
        if (! $order) {
            foreach (array_keys($keys) as $key) {
                RateLimiter::hit($key, 600);
            }
            throw new ApiRefusal(404, 'not_found', __('We could not find an order with this number and mobile number.'));
        }

        if (settings('storefront.track_requires_otp', false)) {
            try {
                if (blank($in['code'] ?? null)) {
                    $demoCode = $otp->send($order->shipping_phone, 'track');
                    throw new ApiRefusal(409, 'code_needed', __('We sent a 6-digit code to your mobile. Enter it to see your order.'), array_filter(['demo_code' => $demoCode]));
                }
                $otp->verify($order->shipping_phone, (string) $in['code'], 'track');
            } catch (OtpException $e) {
                throw new ApiRefusal(422, 'wrong_code', $e->getMessage());
            }
        }

        return $this->answer($order);
    }

    /** The payment page to open. The order is paid only when the gateway tells the shop so: ask for the order again. */
    public function pay(Request $request, string $number): JsonResponse
    {
        $in = $request->validate(['method' => ['required', 'string', 'max:20']]);
        $order = $this->payable($request, $number);
        $this->limit('pay-start:'.$order->id, 10, 60);
        if ($in['method'] === 'manual') {
            throw new ApiRefusal(422, 'payment_refused', __('This payment method is not available.'));
        }
        try {
            $started = $this->payments->start($order, $in['method'], $this->purpose($order));
        } catch (PaymentException $e) {
            throw new ApiRefusal(422, 'payment_refused', $e->getMessage());
        }

        return response()->json(['payment' => ['url' => $started['redirect'], 'amount' => Present::money($started['payment']->amount)]], 201);
    }

    /** "I sent the money": staff check the transaction id before the order counts as paid. */
    public function payManually(Request $request, string $number): JsonResponse
    {
        $in = $request->validate([
            'transaction_id' => ['required', 'string', 'min:6', 'max:30', 'regex:/^[A-Za-z0-9]+$/'],
            'sender' => ['bail', 'required', 'string', 'max:20', fn ($a, $v, $fail) => Phone::isValid($v) ? null : $fail(__('Please enter a valid mobile number.'))],
        ], ['transaction_id.regex' => __('Use only letters and numbers from the SMS.')], ['transaction_id' => __('transaction ID'), 'sender' => __('sender number')]);
        $order = $this->payable($request, $number);
        $this->limit('pay-manual:'.$order->id, 5, 600);
        try {
            $payment = Payment::query()->where('order_id', $order->id)->where('gateway', 'manual')->whereIn('status', Payment::OPEN)->first()
                ?? $this->payments->start($order, 'manual', $this->purpose($order))['payment'];
            $this->payments->submitManual($payment, strtoupper($in['transaction_id']), $in['sender']);
        } catch (PaymentException $e) {
            throw new ApiRefusal(422, 'payment_refused', $e->getMessage());
        }

        return $this->answer($order->refresh());
    }

    /** Cancelled at once, or asked of the shop when it already works on the order. */
    public function cancel(Request $request, string $number, CustomerRequests $requests): JsonResponse
    {
        $in = $request->validate(['reason' => ['required', 'string', 'max:60'], 'details' => ['nullable', 'string', 'max:1000']],
            ['reason.required' => __('Choose a reason.')], ['details' => __('details')]);
        $order = $this->find($request, $number);
        try {
            $cancelled = $requests->cancel($order, $in['reason'], $in['details'] ?? null, $request->ip());
        } catch (ReturnException $e) {
            throw new ApiRefusal(422, 'cannot_cancel', $e->getMessage());
        }

        return response()->json([
            'cancelled' => $cancelled,
            'message' => $cancelled ? __('Your order is cancelled.') : __('We got your request. The shop will reply here.'),
            'order' => Present::order($order->refresh()),
        ]);
    }

    /** The same items in the cart again, at today's price. */
    public function again(Request $request, string $number, OrderAgain $again, CartService $cart): JsonResponse
    {
        $result = $again->fill($this->find($request, $number));
        if ($result['added'] === 0) {
            throw new ApiRefusal(422, 'cannot_add', __('These items cannot be ordered right now.'));
        }

        return response()->json(['left_out' => $result['left_out'], 'cart' => Present::cart($cart)]);
    }

    // ---- helpers ---------------------------------------------------------------

    private function find(Request $request, string $number): Order
    {
        $order = Order::query()->where('order_number', strtoupper($number))->first();
        $me = $this->accounts->current();
        $key = (string) $request->header('X-Order-Key');
        if (! $order || ! (($me && $order->customer_id === $me->id) || ($key !== '' && hash_equals((string) $order->tracking_key, $key)))) {
            throw new ApiRefusal(404, 'not_found', __('Order not found.'));
        }

        return $order;
    }

    private function payable(Request $request, string $number): Order
    {
        $order = $this->find($request, $number);

        return $order->acceptsOnlinePayment() ? $order : throw new ApiRefusal(422, 'payment_refused', __('This order does not need a payment.'));
    }

    private function purpose(Order $order): string
    {
        return $order->paid_amount > 0 ? 'full' : PaymentService::purposeFor($order);
    }

    private function limit(string $key, int $max, int $seconds): void
    {
        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw new ApiRefusal(429, 'too_many_attempts', __('Too many attempts. Please wait a minute and try again.'));
        }
        RateLimiter::hit($key, $seconds);
    }

    private function answer(Order $order): JsonResponse
    {
        return response()->json(['order' => Present::order($order)]);
    }
}
