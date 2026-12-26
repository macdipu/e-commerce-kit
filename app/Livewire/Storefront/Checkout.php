<?php

namespace App\Livewire\Storefront;

use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Checkout\GiftWrap;
use App\Domain\Checkout\IncompleteCheckoutRecorder;
use App\Domain\Checkout\OrderLimits;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Credit\CustomerCredit;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Handover\AtTable;
use App\Domain\Handover\Handover;
use App\Domain\Handover\TimeSlots;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\PaymentManager;
use App\Domain\Payments\PaymentService;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\PricingEngine;
use App\Domain\Shipping\DeliveryCalculator;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use App\Domain\Tracking\Tracking;
use App\Domain\Wholesale\Wholesale;
use App\Livewire\Storefront\Concerns\GuardsCheckout;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One-page, mobile-first checkout. Guest checkout by phone number; email optional.
 * The browser sends only form fields — totals are always computed on the server.
 */
class Checkout extends Component
{
    use GuardsCheckout;

    /** Idempotency key: the same token can only ever create one order. */
    #[Locked]
    public string $checkoutToken = '';

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    /** Delivery, or collect from the shop (Handover). PlaceOrder checks it again. */
    public string $handover = Handover::DELIVERY;

    /** A TimeSlots key; '' = as soon as possible. */
    public string $timeKey = '';

    public string $address = '';

    public ?int $districtId = null;

    public ?int $thanaId = null;

    public string $note = '';

    /** The owner's own checkout questions: question id => answer. */
    public array $orderAnswers = [];

    /** "This is a gift": wrapping at the shop's price, and a message for the gift slip. */
    public bool $gift = false;

    public string $giftMessage = '';

    public bool $differentBilling = false;

    public string $billingName = '';

    public string $billingAddress = '';

    public string $paymentMethod = 'cod';

    public string $couponInput = '';

    /**
     * Coupon accepted by the pricing engine (re-checked on every render and at order time).
     * Locked: the browser cannot set it directly. A code can only get here through
     * applyCoupon(), which limits how many codes one visitor may try per minute.
     */
    #[Locked]
    public ?string $couponCode = null;

    public ?string $couponMessage = null;

    public ?string $error = null;

    /** "I agree to the terms" (pre-ticked; the shop's policy pages are linked next to it). */
    public bool $acceptTerms = true;

    /** "I am at least 18", asked only when the cart has a product with an age limit. */
    public bool $ageConfirmed = false;

    public function mount(): void
    {
        $this->checkoutToken = (string) Str::uuid();
        $this->orderAnswers = OrderQuestions::blank(app(OrderQuestions::class)->forOrder());
        if (AtTable::current()) {
            $this->handover = Handover::TABLE;
        }
        // Signed-in shoppers get their name and number filled in.
        if ($me = app(CustomerAccounts::class)->current()) {
            $this->phone = $this->phone !== '' ? $this->phone : (string) $me->phone;
            $this->name = $this->name !== '' ? $this->name : (string) $me->name;
        }
        if (! app(PaymentManager::class)->codEnabled()) {
            $this->paymentMethod = (string) array_key_first(app(PaymentManager::class)->enabled());
        }
    }

    /** Times differ for delivery and pickup. */
    /** A corrected field drops its old error straight away. */
    public function updated(string $property): void
    {
        $this->resetErrorBag($property);
    }

    public function updatedHandover(): void
    {
        $this->timeKey = '';
        $this->resetErrorBag();
    }

    public function updatedDistrictId(): void
    {
        $this->thanaId = null;
        $this->recordIncomplete();
        // The shopper chose where to deliver: once per cart.
        $cart = app(CartService::class);
        if ($this->districtId && ($track = Tracking::once('AddShippingInfo', (string) $cart->token(), fn () => Tracking::linesData($cart->lines()->filter(fn (CartLine $l) => $l->purchasable))))) {
            $this->dispatch('hs-track', ...$track);
        }
    }

    /** Keep the incomplete checkout up to date as the rest of the form is filled in (only once the phone is valid). */
    public function updatedName(): void
    {
        $this->recordIncomplete();
    }

    public function updatedAddress(): void
    {
        $this->recordIncomplete();
    }

    public function updatedThanaId(): void
    {
        $this->recordIncomplete();
    }

    /** Save an incomplete checkout once the phone number is valid. */
    public function updatedPhone(): void
    {
        $this->updatedPhoneForOtp();
        $this->recordIncomplete();
        $this->previewCod((int) app(CartService::class)->subtotal());
    }

    /** Cash on delivery cannot be picked again once the check said no for this number. */
    public function updatedPaymentMethod(): void
    {
        if ($this->paymentMethod === 'cod' && $this->codBlockedAction !== null) {
            $this->paymentMethod = self::preferredGateway() ?? 'cod';
        }
    }

    public function recordIncomplete(): void
    {
        if (! Phone::isValid($this->phone)) {
            return;
        }
        $key = 'incomplete-checkout:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return;
        }
        RateLimiter::hit($key, 60);

        $cart = app(CartService::class);
        app(IncompleteCheckoutRecorder::class)->record(
            $this->phone,
            $cart->lines()->filter(fn (CartLine $l) => $l->purchasable),
            $cart->token(),
            ['name' => $this->name, 'address' => $this->address, 'district_id' => $this->districtId, 'thana_id' => $this->thanaId],
            array_filter(session('utm', [])),
        );
        // A real phone number is the first sign of a buyer: "Lead", once per number (never a Purchase).
        if ($track = Tracking::once('Lead', (string) Phone::normalize($this->phone), fn () => Tracking::linesData($cart->lines()->filter(fn (CartLine $l) => $l->purchasable)))) {
            $this->dispatch('hs-track', ...$track);
        }
    }

    protected function rules(): array
    {
        $delivers = $this->handover === Handover::DELIVERY;
        $requireDistrict = $delivers && (bool) settings('checkout.require_district', true) && District::inUse();
        $requireThana = $delivers && (bool) settings('checkout.require_thana', false) && District::inUse();

        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', function ($attr, $value, $fail) {
                if (! Phone::isValid($value)) {
                    $fail(__('Please enter a valid mobile number, e.g. 01XXXXXXXXX.'));
                }
            }],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'handover' => ['required', Rule::in($this->fixedHandover() ? [$this->fixedHandover()] : array_keys(Handover::shopperOptions()))],
            'ageConfirmed' => [$this->minAge() ? 'accepted' : 'boolean'],
            'timeKey' => [! TimeSlots::asapAllowed() && TimeSlots::enabled($this->handover) ? 'required' : 'nullable', 'string', 'max:30'],
            'address' => $delivers ? ['required', 'string', 'min:5', 'max:500'] : ['nullable', 'string', 'max:500'],
            'districtId' => [$requireDistrict ? 'required' : 'nullable', 'integer', Rule::exists('districts', 'id')->where('is_active', true)],
            'thanaId' => [$requireThana ? 'required' : 'nullable', 'integer', Rule::exists('thanas', 'id')->where('district_id', $this->districtId)->where('is_active', true)],
            'note' => ['nullable', 'string', 'max:500'],
            'gift' => ['boolean'],
            'giftMessage' => ['nullable', 'string', 'max:'.GiftWrap::MAX_MESSAGE],
            'acceptTerms' => ['accepted'],
            'differentBilling' => ['boolean'],
            'billingName' => [$this->differentBilling ? 'required' : 'nullable', 'string', 'max:120'],
            'billingAddress' => [$this->differentBilling ? 'required' : 'nullable', 'string', 'max:500'],
            'paymentMethod' => ['required', Rule::in($this->methodKeys())],
        ] + OrderQuestions::rules(app(OrderQuestions::class)->forOrder(), 'orderAnswers');
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => __('full name'), 'phone' => __('mobile number'), 'address' => __('address'),
            'districtId' => __('district'), 'ageConfirmed' => __('your age'), 'timeKey' => __('time'), 'thanaId' => __('thana / upazila'), 'giftMessage' => __('gift message'),
        ] + OrderQuestions::attributes(app(OrderQuestions::class)->forOrder(), 'orderAnswers');
    }

    public function applyCoupon(): void
    {
        $key = 'coupon:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 15)) {
            $this->couponMessage = __('Too many attempts. Please wait a minute and try again.');

            return;
        }
        RateLimiter::hit($key, 60);

        $code = Coupon::normalizeCode($this->couponInput);
        if ($code === '') {
            return;
        }
        $quote = app(PricingEngine::class)->quote(app(CartService::class)->lines(), $code, Phone::normalize($this->phone));
        if ($quote->couponError) {
            $this->couponCode = null;
            $this->couponMessage = $quote->couponError;

            return;
        }
        $this->couponCode = $code;
        $this->couponMessage = null;
    }

    public function removeCoupon(): void
    {
        $this->couponCode = null;
        $this->couponInput = '';
        $this->couponMessage = null;
    }

    /** Quantity +/- and delete in "Order review". Prices are recomputed from the catalog. */
    public function changeQuantity(int $itemId, int $delta, CartService $cart): void
    {
        $line = $cart->lines()->firstWhere('itemId', $itemId);
        if (! $line) {
            return;
        }
        if ($delta > 0) {
            // Never more than what is in stock (the cart page has the same rule), or 50 of one item.
            $most = min(Wholesale::most(), $line->available ?? Wholesale::most());
            if ($line->quantity >= $most) {
                return;
            }
            $cart->update($itemId, $line->quantity + 1);
        } else {
            $cart->update($itemId, max(0, $line->quantity - 1));
        }
        $this->dispatch('cart-updated', count: $cart->count(), subtotal: Money::format($cart->subtotal()));
    }

    public function removeLine(int $itemId, CartService $cart): void
    {
        $track = Tracking::removalEvent($cart, $itemId);
        $cart->remove($itemId);
        $this->dispatch('cart-updated', count: $cart->count(), subtotal: Money::format($cart->subtotal()));
        if ($track) {
            $this->dispatch('hs-track', ...$track);
        }
    }

    public function placeOrder(PlaceOrder $placeOrder, CartService $cart): void
    {
        $this->error = null;

        $key = 'checkout:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 30)) { // generous: many BD mobile users share one carrier IP (CGNAT)
            $this->error = __('Too many attempts. Please wait a minute and try again.');

            return;
        }
        RateLimiter::hit($key, 60);

        // Slower limit on top of the burst limit above: orders per hour and per day from one connection.
        $ip = request()->ip();
        if (OrderLimits::ipLimitReached($ip)) {
            $this->error = OrderLimits::message();

            return;
        }

        $this->settleHandover();
        try {
            $this->validate();
        } catch (ValidationException $e) {
            $this->dispatch('checkout-invalid'); // the page scrolls up to the first field to fix
            throw $e;
        }

        // One mobile number can only place a few orders a day (each order sends it an SMS).
        if (OrderLimits::phoneLimitReached((string) Phone::normalize($this->phone), $this->checkoutToken)) {
            $this->error = OrderLimits::message();

            return;
        }

        $lines = $cart->lines();
        if ($lines->isEmpty()) {
            $this->error = __('Your cart is empty.');

            return;
        }

        $min = (int) settings('checkout.min_order_amount', 0);
        if ($min > 0 && $lines->sum(fn (CartLine $l) => $l->total()) < $min) {
            $this->error = __('The minimum order amount is :amount.', ['amount' => Money::format($min)]);

            return;
        }

        $risk = $this->guardCheckout($this->phone, (int) $lines->sum(fn (CartLine $l) => $l->total()));
        if (! $risk) {
            return; // waiting for the SMS code
        }

        // No cash on delivery for this number (low delivery success / high risk): no order is
        // made with cash on delivery. The shopper is moved to bKash (or another online method)
        // and sees why before anything is placed, so nothing reaches the ad pixels either.
        $this->codCheckedPhone = Phone::normalize($this->phone);
        $chose = $this->paymentMethod;
        $this->applyCodDecision($risk);
        if ($risk->decision->needsPayment() && $chose === 'cod' && ! $this->isFree()) {
            $this->error = $this->paymentMethod === 'cod'
                ? __('Cash on delivery is not available for this number. Please call us to order.')
                : __('Cash on delivery is not available for this number. Please pay online to place your order.');

            return;
        }
        // Online payment chosen, or the fraud check asks for an advance → order waits for payment.
        $awaitingPayment = ! $this->isFree() && $this->paymentMethod !== Order::ACCOUNT && ($this->paymentMethod !== 'cod' || $risk->decision->needsPayment());

        // Count this order against the connection's hourly and daily limits.
        if (! OrderLimits::reserveForIp($ip)) {
            $this->error = OrderLimits::message();

            return;
        }

        try {
            $order = $placeOrder->handle(new OrderRequest(
                checkoutToken: $this->checkoutToken,
                riskScore: $risk->score,
                riskDecision: $risk->decision->value,
                riskAssessmentId: $risk->assessmentId,
                phoneVerified: $this->phoneWasVerified($this->phone),
                items: $lines->map(fn (CartLine $l) => ['product_id' => $l->product->id, 'variant_id' => $l->variant?->id, 'quantity' => $l->quantity, 'landing_page_id' => $l->landingPageId, 'answers' => $l->answerInput])->values()->all(),
                name: trim($this->name),
                phone: $this->phone,
                address: trim($this->address),
                districtId: $this->districtId,
                thanaId: $this->thanaId,
                email: trim($this->email) ?: null,
                billing: $this->differentBilling ? ['name' => trim($this->billingName), 'address' => trim($this->billingAddress)] : null,
                note: settings('checkout.show_note', true) ? (trim($this->note) ?: null) : null,
                paymentMethod: $this->paymentMethod,
                source: 'web',
                cartToken: $cart->token(),
                trackingContext: $this->trackingContext(),
                couponCode: $this->couponCode,
                awaitingPayment: $awaitingPayment,
                answers: $this->orderAnswers,
                gift: $this->gift,
                giftMessage: $this->giftMessage,
                handover: $this->handover,
                slot: $this->timeKey !== '' ? $this->timeKey : null,
                tableId: AtTable::current()?->id,
                ageConfirmed: $this->ageConfirmed,
            ));
        } catch (CheckoutException $e) {
            OrderLimits::releaseForIp($ip); // no order was made, so it does not count
            $this->error = $e->getMessage();

            return;
        }

        $cart->clear();

        // The server decides whether the order waits for payment (PlaceOrder may also require it).
        if ($awaitingPayment || $order->is_preorder || $order->status === OrderStatus::PaymentPending) {
            $this->redirectToPayment($order);

            return;
        }
        $this->redirectRoute('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]);
    }

    /** Browser identifiers kept with the order for server-side ad tracking (Phase 10). */
    private function trackingContext(): array
    {
        // Ad cookies, visitor id, ad click, IP and browser (Tracking::context()); consent is kept even when false.
        return Tracking::context() + ['consent' => Tracking::consentGranted()];
    }

    /** Send the customer to the chosen gateway, or to the payment page to choose one. */
    private function redirectToPayment(Order $order): void
    {
        $gateway = app(PaymentManager::class)->enabled()[$this->paymentMethod] ?? null;
        if ($gateway && $gateway->isRedirect()) {
            try {
                $start = app(PaymentService::class)->start($order, $this->paymentMethod, OrderPayment::purposeFor($order));
                if ($start['redirect']) {
                    $this->redirect($start['redirect']);

                    return;
                }
            } catch (PaymentException) {
                // fall through to the payment page, which shows the error and other options
            }
        }
        $this->redirectRoute('orders.pay', ['order' => $order->order_number, 'key' => $order->tracking_key]);
    }

    /** Nothing to send: Handover::forLines() decides, not the customer. */
    private function fixedHandover(): ?string
    {
        return Handover::forLines(app(CartService::class)->lines());
    }

    private function minAge(): ?int
    {
        return app(CartService::class)->lines()->max(fn (CartLine $l) => $l->product->minAge());
    }

    /** Something sent online that costs nothing: no payment, and so no choice of one. */
    private function isFree(): bool
    {
        return $this->handover === Handover::ONLINE
            && app(PricingEngine::class)->quote(app(CartService::class)->lines(), $this->couponCode, Phone::normalize($this->phone), gift: $this->gift, delivers: false)->total() === 0;
    }

    private function settleHandover(): void
    {
        $fixed = $this->fixedHandover();
        if ($fixed) {
            $this->handover = $fixed;
            $this->timeKey = '';
        } elseif (! isset(Handover::shopperOptions()[$this->handover])) {
            $this->handover = Handover::DELIVERY; // the owner may switch it off meanwhile
        }
        if ($this->isFree()) {
            $this->paymentMethod = 'cod';
        } elseif ($this->handover === Handover::ONLINE && $this->paymentMethod === 'cod') {
            $this->paymentMethod = $this->methodKeys()[0] ?? 'cod';
        }
    }

    /** @return list<string> */
    private function methodKeys(): array
    {
        if ($this->isFree()) {
            return ['cod'];
        }
        $keys = array_keys(app(PaymentManager::class)->enabled());
        if (CustomerCredit::may(app(CustomerAccounts::class)->current())) {
            $keys[] = Order::ACCOUNT;
        }

        return app(PaymentManager::class)->codEnabled() && $this->codBlockedAction === null && $this->handover !== Handover::ONLINE ? ['cod', ...$keys] : $keys;
    }

    protected function retryPlaceOrder(): void
    {
        $this->placeOrder(app(PlaceOrder::class), app(CartService::class));
    }

    public function render(): View
    {
        $this->gift = $this->gift && GiftWrap::enabled(); // the owner may switch it off meanwhile
        $cart = app(CartService::class);
        $lines = $cart->lines();
        $calculator = app(DeliveryCalculator::class);
        $this->settleHandover();
        $delivers = $this->handover === Handover::DELIVERY;
        $zone = $delivers ? $calculator->zoneForChoice($this->districtId, $this->thanaId) : null;
        $quote = app(PricingEngine::class)->quote($lines, $this->couponCode, Phone::normalize($this->phone), $zone, gift: $this->gift, delivers: $delivers);
        if ($this->couponCode && $quote->couponError) {
            // e.g. the cart changed and the coupon no longer applies
            $this->couponMessage = $quote->couponError;
            $this->couponCode = null;
            $quote = app(PricingEngine::class)->quote($lines, null, null, $zone, gift: $this->gift, delivers: $delivers);
        }

        return view('livewire.storefront.checkout', [
            'questions' => app(OrderQuestions::class)->forOrder(),
            'lines' => $lines,
            'quote' => $quote,
            'gateways' => app(PaymentManager::class)->enabled(),
            'accountLeft' => CustomerCredit::may($buyer = app(CustomerAccounts::class)->current()) ? max(0, (int) $buyer->credit_limit - CustomerCredit::owed($buyer)) : null,
            'codEnabled' => app(PaymentManager::class)->codEnabled() && $this->handover !== Handover::ONLINE,
            'free' => $this->isFree(),
            'minAge' => $this->minAge(),
            'zone' => $zone,
            'delivers' => $delivers,
            'ways' => $this->fixedHandover() ? [] : Handover::shopperOptions(),
            'times' => TimeSlots::choices($this->handover),
            'districts' => District::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'name_bn']),
            'thanas' => $this->districtId
                ? Thana::query()->where('district_id', $this->districtId)->where('is_active', true)->orderByDesc('is_metro')->orderBy('name')->get(['id', 'name', 'name_bn'])
                : collect(),
            'preorderAdvance' => PlaceOrder::preorderAdvance($lines->all()),
            'blocked' => $lines->contains(fn (CartLine $l) => ! $l->purchasable || ! $l->hasEnoughStock()),
        ]);
    }
}
