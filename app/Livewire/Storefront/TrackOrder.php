<?php

namespace App\Livewire\Storefront;

use App\Domain\Fraud\OtpException;
use App\Domain\Fraud\OtpService;
use App\Domain\Orders\Models\Order;
use App\Domain\Support\Phone;
use App\Livewire\Storefront\Concerns\OrdersAgain;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Customer order tracking: order number + the phone used for the order.
 * Optional SMS code (setting storefront.track_requires_otp). A secret link
 * (?order=…&key=…, from the thank-you page) opens the order directly.
 * Attempts are rate limited per visitor and per order number so order
 * numbers cannot be guessed.
 */
class TrackOrder extends Component
{
    use OrdersAgain;

    public string $orderNumber = '';

    public string $phone = '';

    public string $code = '';

    #[Locked]
    public string $stage = 'form';   // form | otp | result

    #[Locked]
    public ?int $orderId = null;

    #[Locked]
    public ?string $demoCode = null;

    public function mount(): void
    {
        $number = strtoupper(trim((string) request()->query('order', '')));
        $key = (string) request()->query('key', '');
        if ($number !== '' && $key !== '') {
            $order = Order::query()->where('order_number', $number)->first(['id', 'tracking_key']);
            if ($order && hash_equals((string) $order->tracking_key, $key)) {
                $this->orderId = $order->id;
                $this->stage = 'result';
            }
        }
        $this->orderNumber = $number;
    }

    public function find(OtpService $otp): void
    {
        $this->validate([
            'orderNumber' => ['required', 'string', 'max:30'],
            'phone' => ['required', 'string', 'max:20'],
        ], attributes: ['orderNumber' => __('order number'), 'phone' => __('mobile number')]);

        $number = strtoupper(trim($this->orderNumber));
        $ipKey = 'track-ip:'.request()->ip();
        $orderKey = 'track-order:'.$number;
        if (RateLimiter::tooManyAttempts($ipKey, 15) || RateLimiter::tooManyAttempts($orderKey, 5)) {
            $this->addError('orderNumber', __('Too many tries. Please wait a few minutes and try again.'));

            return;
        }

        $phone = Phone::normalize($this->phone);
        $order = $phone ? Order::query()->where('order_number', $number)->where('shipping_phone', $phone)->first(['id', 'shipping_phone']) : null;

        if (! $order) {
            RateLimiter::hit($ipKey, 600);
            RateLimiter::hit($orderKey, 600);
            $this->addError('orderNumber', __('We could not find an order with this number and mobile number.'));

            return;
        }

        if (settings('storefront.track_requires_otp', false)) {
            try {
                $this->demoCode = $otp->send($order->shipping_phone, 'track');
            } catch (OtpException $e) {
                $this->addError('phone', $e->getMessage());

                return;
            }
            $this->orderId = $order->id;
            $this->stage = 'otp';

            return;
        }

        $this->orderId = $order->id;
        $this->stage = 'result';
    }

    public function verify(OtpService $otp): void
    {
        if ($this->stage !== 'otp' || ! $this->orderId) {
            return;
        }
        $this->validate(['code' => ['required', 'digits:6']], attributes: ['code' => __('code')]);
        $order = Order::query()->findOrFail($this->orderId, ['id', 'shipping_phone']);

        try {
            $otp->verify($order->shipping_phone, $this->code, 'track');
        } catch (OtpException $e) {
            $this->addError('code', $e->getMessage());

            return;
        }

        $this->stage = 'result';
        $this->demoCode = null;
    }

    /** The customer cancelled below: show the order as it is now. */
    #[On('order-changed')]
    public function showChange(): void {}

    /** The same items in the cart again; only after the visitor proved the order is theirs. */
    public function orderAgain(): void
    {
        if ($this->stage === 'result' && $this->orderId) {
            $this->putInCart(Order::query()->findOrFail($this->orderId));
        }
    }

    public function startOver(): void
    {
        $this->reset('orderNumber', 'phone', 'code', 'stage', 'orderId', 'demoCode');
    }

    public function render(): View
    {
        $order = $this->stage === 'result' && $this->orderId
            ? Order::query()->with(['items.serials', 'history' => fn ($q) => $q->oldest('id'), 'shipments' => fn ($q) => $q->latest('id')])->find($this->orderId)
            : null;

        return view('livewire.storefront.track-order', ['order' => $order]);
    }
}
