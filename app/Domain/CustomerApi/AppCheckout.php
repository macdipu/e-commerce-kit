<?php

namespace App\Domain\CustomerApi;

use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Checkout\GiftWrap;
use App\Domain\Checkout\OrderLimits;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Credit\CustomerCredit;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Fraud\OtpException;
use App\Domain\Fraud\OtpService;
use App\Domain\Fraud\RiskEngine;
use App\Domain\Handover\Handover;
use App\Domain\Handover\TimeSlots;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\PaymentManager;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\PricingEngine;
use App\Domain\Promotions\Quote;
use App\Domain\Shipping\DeliveryCalculator;
use App\Domain\Shipping\Models\District;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Checkout for a customer app: the cart becomes an order with the same rules as the checkout page
 * (App\Livewire\Storefront\Checkout). The app sends only choices. Prices, discounts, delivery charge, stock and
 * totals come from PricingEngine and PlaceOrder; the fraud check, the SMS code and the order limits are shared too.
 */
class AppCheckout
{
    private const VERIFIED_MINUTES = 120;

    public function __construct(
        private CartService $cart,
        private PricingEngine $pricing,
        private DeliveryCalculator $delivery,
        private PaymentManager $payments,
        private CustomerAccounts $accounts,
        private OrderQuestions $questions,
        private RiskEngine $risk,
        private OtpService $otp,
        private PlaceOrder $placeOrder,
    ) {}

    /**
     * What the order would cost, and what can be chosen. Saves nothing.
     *
     * @param  array<string, mixed>  $in
     * @return array<string, mixed>
     */
    public function quote(array $in, string $ip): array
    {
        $in = Validator::make($in, [
            'handover' => ['nullable', 'string', 'max:20'],
            'district_id' => ['nullable', 'integer'],
            'thana_id' => ['nullable', 'integer'],
            'phone' => ['nullable', 'string', 'max:20'],
            'coupon' => ['nullable', 'string', 'max:60'],
            'gift' => ['nullable', 'boolean'],
        ])->validate();
        $lines = $this->cart->lines();
        $fixed = Handover::forLines($lines);
        $options = $fixed ? [] : Handover::shopperOptions();
        $handover = $fixed ?? (isset($options[$in['handover'] ?? '']) ? $in['handover'] : Handover::DELIVERY);
        $coupon = $this->coupon($in, $lines, $ip);
        $quote = $this->price($lines, $handover, $in, $coupon['code']);
        $free = $handover === Handover::ONLINE && $quote->total() === 0;

        return Present::totals($quote, $lines) + [
            'coupon' => $coupon['asked'] === null ? null : ['code' => $coupon['asked'], 'applied' => $coupon['code'] !== null, 'message' => $coupon['message']],
            'handover' => $handover,
            'handover_options' => collect($options)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values()->all(),
            'time_required' => ! $fixed && ! TimeSlots::asapAllowed() && TimeSlots::enabled($handover),
            'times' => $fixed ? [] : collect(TimeSlots::choices($handover))->map(fn (array $times, string $day) => [
                'day' => $day, 'times' => collect($times)->map(fn (array $t, string $key) => ['key' => $key, 'label' => $t['label'], 'full' => $t['full']])->values()->all(),
            ])->values()->all(),
            'payment_methods' => $this->methods($handover, $free),
            'preorder_advance_percent' => PlaceOrder::preorderAdvance($lines->all()),
            'min_age' => $this->minAge($lines),
            'can_order' => $lines->isNotEmpty() && $lines->every(fn (CartLine $l) => $l->purchasable && $l->hasEnoughStock()) && $quote->subtotal >= $this->minimum(),
        ];
    }

    /**
     * Place the order. The same Idempotency-Key and phone always give the same order, never a second one.
     *
     * @param  array<string, mixed>  $in
     * @return array{order: Order, repeated: bool}
     *
     * @throws ApiRefusal
     */
    public function place(array $in, Request $request): array
    {
        $ip = (string) $request->ip();
        if (RateLimiter::tooManyAttempts('checkout:'.$ip, 30)) {
            throw new ApiRefusal(429, 'too_many_attempts', __('Too many attempts. Please wait a minute and try again.'));
        }
        RateLimiter::hit('checkout:'.$ip, 60);

        $key = trim((string) $request->header('Idempotency-Key'));
        if (strlen($key) < 16 || strlen($key) > 200) {
            throw new ApiRefusal(422, 'idempotency_key_needed', 'Send an Idempotency-Key header: a new random text of 16 to 200 characters for each order, the same one when you try again.');
        }
        // A repeat after a lost answer: the cart is already empty, so this is looked at first.
        $phone = is_string($in['phone'] ?? null) ? Phone::normalize($in['phone']) : null;
        $token = self::checkoutToken($key, (string) $phone);
        if ($phone && $existing = Order::query()->where('checkout_token', $token)->first()) {
            return ['order' => $existing, 'repeated' => true];
        }
        if (OrderLimits::ipLimitReached($ip)) {
            throw new ApiRefusal(429, 'too_many_orders', OrderLimits::message());
        }

        $lines = $this->cart->lines();
        if ($lines->isEmpty()) {
            throw new ApiRefusal(422, 'cart_empty', __('Your cart is empty.'));
        }
        $subtotal = (int) $lines->sum(fn (CartLine $l) => $l->total());
        if ($subtotal < $this->minimum()) {
            throw new ApiRefusal(422, 'below_minimum', __('The minimum order amount is :amount.', ['amount' => Money::format($this->minimum())]));
        }

        $fixed = Handover::forLines($lines);
        $handover = $fixed ?? (is_string($in['handover'] ?? null) ? $in['handover'] : Handover::DELIVERY);
        $coupon = $this->coupon($in, $lines, $ip);
        if ($coupon['message'] !== null) {
            throw new ApiRefusal(422, 'coupon_refused', $coupon['message']);
        }
        $free = $handover === Handover::ONLINE && $this->price($lines, $handover, $in, $coupon['code'])->total() === 0;
        $in = $this->validated(['handover' => $handover, 'payment_method' => $free ? 'cod' : ($in['payment_method'] ?? null)] + $in, $lines, $fixed, $free);
        if (OrderLimits::phoneLimitReached((string) $phone, $token)) {
            throw new ApiRefusal(429, 'too_many_orders', OrderLimits::message());
        }

        // The same fraud check as the checkout page.
        $risk = $this->risk->assess((string) $phone, $subtotal, $ip);
        $verified = (bool) Cache::get($this->otpKey('verified', (string) $phone));
        if ($risk->decision->needsOtp() && ! $verified) {
            $this->askForCode((string) $phone);
        }
        $method = (string) $in['payment_method'];
        if ($risk->decision->needsPayment() && $method === 'cod' && ! $free) {
            $online = Present::gateways();
            throw new ApiRefusal(409, 'pay_online', $online === []
                ? __('Cash on delivery is not available for this number. Please call us to order.')
                : __('Cash on delivery is not available for this number. Please pay online to place your order.'), ['payment_methods' => $online]);
        }
        if (! OrderLimits::reserveForIp($ip)) {
            throw new ApiRefusal(429, 'too_many_orders', OrderLimits::message());
        }

        try {
            $order = $this->placeOrder->handle(new OrderRequest(
                checkoutToken: $token,
                items: $lines->map(fn (CartLine $l) => ['product_id' => $l->product->id, 'variant_id' => $l->variant?->id, 'quantity' => $l->quantity, 'landing_page_id' => $l->landingPageId, 'answers' => $l->answerInput])->values()->all(),
                name: trim((string) $in['name']),
                phone: (string) $phone,
                address: trim((string) ($in['address'] ?? '')),
                districtId: isset($in['district_id']) ? (int) $in['district_id'] : null,
                thanaId: isset($in['thana_id']) ? (int) $in['thana_id'] : null,
                email: trim((string) ($in['email'] ?? '')) ?: null,
                note: settings('checkout.show_note', true) ? (trim((string) ($in['note'] ?? '')) ?: null) : null,
                paymentMethod: $method,
                source: 'app',
                cartToken: $this->cart->token(),
                // An app has no ad cookies and no consent banner: its orders are never sent to ad platforms.
                trackingContext: ['ip' => $ip, 'user_agent' => mb_substr((string) $request->userAgent(), 0, 400), 'consent' => false],
                couponCode: $coupon['code'],
                riskScore: $risk->score,
                riskDecision: $risk->decision->value,
                riskAssessmentId: $risk->assessmentId,
                phoneVerified: $verified,
                awaitingPayment: ! $free && $method !== Order::ACCOUNT && ($method !== 'cod' || $risk->decision->needsPayment()),
                answers: (array) ($in['answers'] ?? []),
                gift: (bool) ($in['gift'] ?? false),
                giftMessage: $in['gift_message'] ?? null,
                handover: $handover,
                slot: ! $fixed && filled($in['time'] ?? null) ? (string) $in['time'] : null,
                ageConfirmed: (bool) ($in['age_confirmed'] ?? false),
            ));
        } catch (CheckoutException $e) {
            OrderLimits::releaseForIp($ip); // no order was made, so it does not count
            throw new ApiRefusal(422, 'order_refused', $e->getMessage());
        }
        $this->cart->clear();

        return ['order' => $order, 'repeated' => false];
    }

    /** The customer typed the SMS code that place() asked for. It counts for this cart and number only. */
    public function verify(string $phone, string $code): void
    {
        $phone = (string) Phone::normalize($phone);
        if (! $this->cart->current()) {
            throw new ApiRefusal(422, 'cart_empty', __('Your cart is empty.'));
        }
        try {
            $this->otp->verify($phone, $code, 'checkout');
        } catch (OtpException $e) {
            throw new ApiRefusal(422, 'wrong_code', $e->getMessage());
        }
        Cache::put($this->otpKey('verified', $phone), true, now()->addMinutes(self::VERIFIED_MINUTES));
    }

    // ---- helpers ---------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $in
     * @param  Collection<int, CartLine>  $lines
     * @return array<string, mixed>
     */
    private function validated(array $in, Collection $lines, ?string $fixed, bool $free): array
    {
        $delivers = $in['handover'] === Handover::DELIVERY;
        $areas = $delivers && District::inUse();
        $questions = $this->questions->forOrder();

        return Validator::make($in, [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['bail', 'required', 'string', fn ($attr, $value, $fail) => Phone::isValid($value) ? null : $fail(__('Please enter a valid mobile number, e.g. 01712345678.'))],
            'email' => ['nullable', 'string', 'email:rfc', 'max:190'],
            'handover' => ['required', 'string', Rule::in($fixed ? [$fixed] : array_keys(Handover::shopperOptions()))],
            'time' => [! $fixed && ! TimeSlots::asapAllowed() && TimeSlots::enabled($in['handover']) ? 'required' : 'nullable', 'string', 'max:30'],
            'address' => $delivers ? ['required', 'string', 'min:5', 'max:500'] : ['nullable', 'string', 'max:500'],
            'district_id' => [$areas && settings('checkout.require_district', true) ? 'required' : 'nullable', 'integer', Rule::exists('districts', 'id')->where('is_active', true)],
            'thana_id' => [$areas && settings('checkout.require_thana', false) ? 'required' : 'nullable', 'integer',
                Rule::exists('thanas', 'id')->where('district_id', is_numeric($in['district_id'] ?? null) ? (int) $in['district_id'] : 0)->where('is_active', true)],
            'note' => ['nullable', 'string', 'max:500'],
            'gift' => ['nullable', 'boolean'],
            'gift_message' => ['nullable', 'string', 'max:'.GiftWrap::MAX_MESSAGE],
            'payment_method' => ['required', 'string', Rule::in(array_column($this->methods($in['handover'], $free), 'key'))],
            'age_confirmed' => [$this->minAge($lines) ? 'accepted' : 'nullable'],
            'answers' => ['nullable', 'array'],
        ] + OrderQuestions::rules($questions, 'answers'), [], [
            'name' => __('full name'), 'phone' => __('mobile number'), 'address' => __('address'), 'district_id' => __('district'),
            'thana_id' => __('thana / upazila'), 'age_confirmed' => __('your age'), 'time' => __('time'), 'gift_message' => __('gift message'),
        ] + OrderQuestions::attributes($questions, 'answers'))->validate();
    }

    /**
     * A code that does not work counts as a try, so codes cannot be guessed.
     *
     * @param  array<string, mixed>  $in
     * @param  Collection<int, CartLine>  $lines
     * @return array{asked: string|null, code: string|null, message: string|null}
     */
    private function coupon(array $in, Collection $lines, string $ip): array
    {
        $code = is_string($in['coupon'] ?? null) ? Coupon::normalizeCode($in['coupon']) : '';
        if ($code === '') {
            return ['asked' => null, 'code' => null, 'message' => null];
        }
        $message = null;
        if (RateLimiter::tooManyAttempts('coupon:'.$ip, 15)) {
            $message = __('Too many attempts. Please wait a minute and try again.');
        } elseif ($message = $this->pricing->quote($lines, $code, Phone::normalize($in['phone'] ?? null))->couponError) {
            RateLimiter::hit('coupon:'.$ip, 60);
        }

        return ['asked' => $code, 'code' => $message === null ? $code : null, 'message' => $message];
    }

    /**
     * @param  Collection<int, CartLine>  $lines
     * @param  array<string, mixed>  $in
     */
    private function price(Collection $lines, string $handover, array $in, ?string $coupon): Quote
    {
        $delivers = $handover === Handover::DELIVERY;
        $id = fn (string $key): ?int => is_numeric($in[$key] ?? null) ? (int) $in[$key] : null;

        return $this->pricing->quote($lines, $coupon, Phone::normalize(is_string($in['phone'] ?? null) ? $in['phone'] : null),
            $delivers ? $this->delivery->zoneForChoice($id('district_id'), $id('thana_id')) : null,
            gift: filter_var($in['gift'] ?? false, FILTER_VALIDATE_BOOL) && GiftWrap::enabled(), delivers: $delivers);
    }

    /** @return list<array<string, mixed>> */
    private function methods(string $handover, bool $free): array
    {
        $cod = ['key' => 'cod', 'label' => __('Cash on delivery'), 'kind' => 'cod', 'instructions' => null];
        if ($free) {
            return [['label' => __('Free')] + $cod];
        }
        $methods = $this->payments->codEnabled() && $handover !== Handover::ONLINE ? [$cod] : [];
        array_push($methods, ...Present::gateways());
        if (CustomerCredit::may($this->accounts->current())) {
            $methods[] = ['key' => Order::ACCOUNT, 'label' => __('Pay later, on your account'), 'kind' => 'account', 'instructions' => null];
        }

        return $methods;
    }

    /** @param  Collection<int, CartLine>  $lines */
    private function minAge(Collection $lines): ?int
    {
        return $lines->max(fn (CartLine $l) => $l->product->minAge());
    }

    private function minimum(): int
    {
        return max(0, (int) settings('checkout.min_order_amount', 0));
    }

    /** Sends a code, but not again within a minute: a repeated order request must not make the first code useless. */
    private function askForCode(string $phone): never
    {
        $demoCode = null;
        if (Cache::add($this->otpKey('sent', $phone), true, 60)) {
            try {
                $demoCode = $this->otp->send($phone, 'checkout');
            } catch (OtpException $e) {
                Cache::forget($this->otpKey('sent', $phone));
                throw new ApiRefusal(429, 'code_not_sent', $e->getMessage());
            }
        }

        throw new ApiRefusal(409, 'code_needed', __('We sent a 6-digit code to :phone.', ['phone' => $phone]), array_filter(['demo_code' => $demoCode]));
    }

    private function otpKey(string $what, string $phone): string
    {
        return 'app-checkout-'.$what.':'.hash('sha256', $this->cart->token().'|'.$phone);
    }

    /** Orders keep a UUID-shaped token; this one always comes out the same for the same key and phone. */
    private static function checkoutToken(string $key, string $phone): string
    {
        $h = hash('sha256', 'app|'.$phone.'|'.$key);

        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-a'.substr($h, 17, 3).'-'.substr($h, 20, 12);
    }
}
