<?php

namespace App\Livewire\Storefront;

use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAlert;
use App\Domain\Catalog\Services\ProductAlerts;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Checkout\GiftWrap;
use App\Domain\Checkout\IncompleteCheckoutRecorder;
use App\Domain\Checkout\OrderLimits;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Handover\Handover;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Landing\Models\LandingPageProduct;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\PaymentManager;
use App\Domain\Payments\PaymentService;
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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The order form embedded in a landing page: choose quantities of the page's
 * products and order in one step (or add them to the cart). Prices, offers
 * and free delivery are computed by the shared PricingEngine.
 */
class LandingOrder extends Component
{
    use GuardsCheckout;

    #[Locked]
    public int $pageId;

    #[Locked]
    public string $buttonText = '';

    #[Locked]
    public string $checkoutToken = '';

    /** landing_page_products.id => quantity */
    public array $quantities = [];

    public string $name = '';

    public string $phone = '';

    public string $address = '';

    public ?int $districtId = null;

    public ?int $thanaId = null;

    public string $note = '';

    /** The owner's own questions: question id => answer, and per offer: offer id => (question id => answer). */
    public array $orderAnswers = [];

    public array $itemAnswers = [];

    public ?string $error = null;

    /** Joined this page's pre-order waitlist. */
    public bool $joined = false;

    public function mount(int $pageId, string $buttonText = ''): void
    {
        $this->pageId = $pageId;
        $this->buttonText = $buttonText;
        $this->checkoutToken = (string) Str::uuid();
        $questions = app(OrderQuestions::class);
        $this->orderAnswers = OrderQuestions::blank($questions->forOrder());
        foreach ($this->offers() as $offer) {
            if ($offer->product && $blank = OrderQuestions::blank($questions->forProduct($offer->product))) {
                $this->itemAnswers[$offer->id] = $blank;
            }
            $this->quantities[$offer->id] = $offer->is_preselected ? max(1, $offer->default_quantity) : 0;
        }
    }

    /** Asked only for a product with an age limit. */
    public bool $ageConfirmed = false;

    public bool $gift = false;

    public string $giftMessage = '';

    private function page(): LandingPage
    {
        return once(fn () => LandingPage::query()->findOrFail($this->pageId));
    }

    /** @return Collection<int, LandingPageProduct> */
    private function offers(): Collection
    {
        return once(fn () => LandingPageProduct::query()->where('landing_page_id', $this->pageId)
            ->with(['product' => fn ($q) => $q->with(['primaryImage', 'bundleItems.component', 'bundleItems.componentVariant']), 'variant.image'])
            ->orderBy('position')->get()
            // Only what a shopper can really buy: a product that is still a draft or was taken
            // down would only end in "no longer available" after the form is filled in.
            ->filter(fn (LandingPageProduct $o) => $o->product !== null && $o->product->isVisible()
                && ($o->product_variant_id === null || $o->variant !== null))->values());
    }

    /**
     * The owner may change the page while a shopper has it open. Bring the chosen quantities in
     * line with the products the page sells now. True when something the shopper chose is gone.
     */
    private function syncQuantities(): bool
    {
        $ids = $this->offers()->pluck('id')->all();
        $lost = false;
        foreach ($this->quantities as $id => $quantity) {
            if (! in_array((int) $id, $ids, true)) {
                $lost = $lost || (int) $quantity > 0;
                unset($this->quantities[$id]);
            }
        }
        foreach ($ids as $id) {
            $this->quantities[$id] ??= 0;
        }

        return $lost;
    }

    public function increment(int $offerId): void
    {
        if (array_key_exists($offerId, $this->quantities)) {
            $this->quantities[$offerId] = min(CartService::MAX_QUANTITY, (int) $this->quantities[$offerId] + 1);
        }
    }

    public function decrement(int $offerId): void
    {
        if (array_key_exists($offerId, $this->quantities)) {
            $this->quantities[$offerId] = max(0, (int) $this->quantities[$offerId] - 1);
        }
    }

    public function updatedDistrictId(): void
    {
        $this->thanaId = null;
    }

    /** The shopper began to fill in the form: "InitiateCheckout", once per page and visit. */
    public function updated(string $property): void
    {
        if (! in_array($property, ['name', 'phone', 'address', 'districtId'], true) || ! $this->page()->trackingEnabled()) {
            return;
        }
        if ($track = Tracking::once('InitiateCheckout', 'landing:'.$this->pageId, fn () => Tracking::linesData($this->lines()))) {
            $this->dispatch('hs-track', ...$track);
        }
    }

    public function updatedPhone(): void
    {
        $this->updatedPhoneForOtp();
        $this->previewCod((int) $this->lines()->sum(fn (CartLine $l) => $l->total()));
        if (! Phone::isValid($this->phone) || RateLimiter::tooManyAttempts('incomplete-checkout:'.request()->ip(), 20)) {
            return;
        }
        RateLimiter::hit('incomplete-checkout:'.request()->ip(), 60);
        app(IncompleteCheckoutRecorder::class)->record($this->phone, $this->lines(), null, ['name' => $this->name], array_filter(session('utm', [])));
        if ($this->page()->trackingEnabled() && ($track = Tracking::once('Lead', (string) Phone::normalize($this->phone), fn () => Tracking::linesData($this->lines())))) {
            $this->dispatch('hs-track', ...$track);
        }
    }

    /** @return Collection<int, CartLine> */
    private function lines(): Collection
    {
        $lines = collect();
        foreach ($this->offers() as $offer) {
            $qty = (int) ($this->quantities[$offer->id] ?? 0);
            if ($qty > 0) {
                $lines->push(CartService::price($offer->product, $offer->variant, min($qty, CartService::MAX_QUANTITY), null, $this->pageId, (array) ($this->itemAnswers[$offer->id] ?? []), Wholesale::signedIn()));
            }
        }

        return $lines;
    }

    /**
     * The owner's own questions for the chosen products (and the order itself).
     *
     * @return array{0: array<string, list<mixed>>, 1: array<string, string>} rules, names
     */
    private function answerRules(bool $withOrder): array
    {
        $all = app(OrderQuestions::class);
        $rules = $withOrder ? OrderQuestions::rules($all->forOrder(), 'orderAnswers') : [];
        $labels = $withOrder ? OrderQuestions::attributes($all->forOrder(), 'orderAnswers') : [];
        foreach ($this->offers() as $offer) {
            if ((int) ($this->quantities[$offer->id] ?? 0) > 0) {
                $rules += OrderQuestions::rules($all->forProduct($offer->product), 'itemAnswers.'.$offer->id);
                $labels += OrderQuestions::attributes($all->forProduct($offer->product), 'itemAnswers.'.$offer->id);
            }
        }

        return [$rules, $labels];
    }

    /** Nothing to wrap when it is sent online or done at a set time. */
    private function giftWrap(): bool
    {
        return $this->gift && GiftWrap::enabled() && ! Handover::forLines($this->lines());
    }

    private function minAge(): ?int
    {
        return $this->lines()->max(fn (CartLine $l) => $l->product->minAge());
    }

    /** Alternative to ordering here: put the selection in the shop cart. */
    public function addToCart(CartService $cart): void
    {
        if ((string) $this->page()->setting('preorder_mode', 'off') !== 'off') {
            return; // pre-order pages order from the page itself
        }
        [$rules, $labels] = $this->answerRules(withOrder: false);
        if ($rules !== []) {
            $this->validate($rules, [], $labels);
        }
        foreach ($this->offers() as $offer) {
            $qty = (int) ($this->quantities[$offer->id] ?? 0);
            if ($qty > 0) {
                try {
                    $cart->add($offer->product, $offer->variant, $qty, $this->pageId, (array) ($this->itemAnswers[$offer->id] ?? []));
                } catch (\InvalidArgumentException $e) {
                    $this->error = $e->getMessage();

                    return;
                }
            }
        }
        $this->redirectRoute('cart');
    }

    public function placeOrder(PlaceOrder $placeOrder): void
    {
        $this->error = null;
        if ($this->page()->setting('preorder_mode') === Product::PREORDER_WAITLIST) {
            return; // coming soon: only the waitlist
        }
        if ($this->syncQuantities()) {
            $this->error = __('This offer has just been updated. Please check your order and press the button again.');

            return;
        }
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

        [$rules, $labels] = $this->answerRules(withOrder: true);
        $fixed = Handover::forLines($this->lines()); // nothing to send: no address
        $this->validate([
            'quantities' => ['array'],
            'quantities.*' => ['integer', 'min:0', 'max:'.CartService::MAX_QUANTITY],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', fn ($a, $v, $fail) => Phone::isValid($v) ? null : $fail(__('Please enter a valid mobile number, e.g. 01712345678.'))],
            'address' => $fixed ? ['nullable', 'string', 'max:500'] : ['required', 'string', 'min:5', 'max:500'],
            'ageConfirmed' => [$this->minAge() ? 'accepted' : 'boolean'],
            'districtId' => [! $fixed && settings('checkout.require_district', true) ? 'required' : 'nullable', 'integer', Rule::exists('districts', 'id')->where('is_active', true)],
            'thanaId' => [! $fixed && settings('checkout.require_thana', false) ? 'required' : 'nullable', 'integer', Rule::exists('thanas', 'id')->where('district_id', $this->districtId)],
            'note' => ['nullable', 'string', 'max:500'],
            'gift' => ['boolean'],
            'giftMessage' => ['nullable', 'string', 'max:'.GiftWrap::MAX_MESSAGE],
            ...$rules,
        ], [], [...$labels, 'name' => __('full name'), 'phone' => __('mobile number'), 'address' => __('address'), 'districtId' => __('district'), 'thanaId' => __('thana / upazila')]);

        $offerIds = $this->offers()->pluck('id')->all();
        $items = [];
        foreach ($this->offers() as $offer) {
            $qty = (int) ($this->quantities[$offer->id] ?? 0);
            if ($qty > 0 && in_array($offer->id, $offerIds, true)) {
                $items[] = ['product_id' => $offer->product_id, 'variant_id' => $offer->product_variant_id, 'quantity' => $qty, 'landing_page_id' => $this->pageId, 'answers' => (array) ($this->itemAnswers[$offer->id] ?? [])];
            }
        }
        if ($items === []) {
            $this->error = __('Please choose at least one product.');

            return;
        }

        $min = (int) settings('checkout.min_order_amount', 0);
        if ($min > 0 && $this->lines()->sum(fn (CartLine $l) => $l->total()) < $min) {
            $this->error = __('The minimum order amount is :amount.', ['amount' => Money::format($min)]);

            return;
        }

        // One mobile number can only place a few orders a day (each order sends it an SMS).
        if (OrderLimits::phoneLimitReached((string) Phone::normalize($this->phone), $this->checkoutToken)) {
            $this->error = OrderLimits::message();

            return;
        }

        $risk = $this->guardCheckout($this->phone, (int) $this->lines()->sum(fn (CartLine $l) => $l->total()));
        if (! $risk) {
            return; // waiting for the SMS code
        }
        $awaitingPayment = $risk->decision->needsPayment();
        $this->codCheckedPhone = Phone::normalize($this->phone);
        $this->applyCodDecision($risk);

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
                awaitingPayment: $awaitingPayment,
                items: $items,
                name: trim($this->name),
                phone: $this->phone,
                address: trim($this->address),
                districtId: $this->districtId,
                thanaId: $this->thanaId,
                note: trim($this->note) ?: null,
                answers: $this->orderAnswers,
                source: 'landing',
                landingPageId: $this->pageId,
                ageConfirmed: $this->ageConfirmed,
                gift: $this->giftWrap(),
                giftMessage: $this->giftMessage,
                trackingContext: [
                    ...Tracking::context(),
                    // Kept even when false (array_filter would drop it): the server-side tracker skips
                    // orders without consent, and pages set to "No tracking" never send a Purchase.
                    'consent' => $this->page()->trackingEnabled() && Tracking::consentGranted(),
                    ...($this->page()->trackingEnabled() ? [] : ['tracking_off' => true]),
                ],
            ));
        } catch (CheckoutException $e) {
            OrderLimits::releaseForIp($ip); // no order was made, so it does not count
            $this->error = $e->getMessage();

            return;
        }

        // The server decides whether the order waits for payment: a risky order, a pre-order,
        // or cash on delivery switched off (PlaceOrder then makes it wait for online payment).
        $toPayPage = $awaitingPayment || $order->is_preorder || $order->status === OrderStatus::PaymentPending;
        if ($toPayPage && $this->redirectToGateway($order)) {
            return;
        }
        $this->redirectRoute($toPayPage ? 'orders.pay' : 'orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]);
    }

    /** Cash on delivery not allowed: go straight to bKash (or the first online method) when it is on. */
    private function redirectToGateway(Order $order): bool
    {
        $key = self::preferredGateway();
        $gateway = $key ? (app(PaymentManager::class)->enabled()[$key] ?? null) : null;
        if (! $gateway || ! $gateway->isRedirect()) {
            return false;
        }
        try {
            $start = app(PaymentService::class)->start($order, $key, OrderPayment::purposeFor($order));
        } catch (PaymentException) {
            return false; // the payment page shows the error and other options
        }
        if (! $start['redirect']) {
            return false;
        }
        $this->redirect($start['redirect']);

        return true;
    }

    /** Coming-soon page: join its waitlist (one SMS when the pre-order opens). */
    public function joinWaitlist(ProductAlerts $alerts): void
    {
        $page = $this->page();
        abort_unless($page->setting('preorder_mode') === Product::PREORDER_WAITLIST, 404);
        $this->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['required', 'string', fn ($a, $v, $fail) => Phone::isValid($v) ? null : $fail(__('Please enter a valid mobile number, e.g. 01712345678.'))],
        ], [], ['phone' => __('mobile number')]);
        $key = 'product-alert:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $this->error = __('Too many attempts. Please wait a minute and try again.');

            return;
        }
        RateLimiter::hit($key, 600);
        // Daily limit per connection, on top of the 10-minute one above.
        if (! ProductAlerts::allowSignUpFrom(request()->ip())) {
            $this->error = __('Too many sign-ups from here today. Please try again tomorrow.');

            return;
        }
        $joinedAny = false;
        foreach ($this->offers() as $offer) {
            try {
                $alerts->subscribe($offer->product, $this->phone, ProductAlert::WAITLIST, $this->name, app(CustomerAccounts::class)->current(), $page);
                $joinedAny = true;
            } catch (\InvalidArgumentException $e) {
                // This number or product already has too many sign-ups waiting.
                $this->error = $e->getMessage();
            }
        }
        if ($joinedAny) {
            $this->error = null;
            $this->joined = true;
        }
    }

    protected function retryPlaceOrder(): void
    {
        $this->placeOrder(app(PlaceOrder::class));
    }

    public function render(): View
    {
        $page = $this->page();
        $calculator = app(DeliveryCalculator::class);
        $zone = $this->districtId ? $calculator->zoneFor($this->districtId, $this->thanaId) : null;
        $lines = $this->lines();
        $fixed = Handover::forLines($lines);
        $quote = app(PricingEngine::class)->quote($lines, null, Phone::normalize($this->phone), $zone, $page->isLive() ? $page : null, gift: $this->giftWrap(), delivers: ! $fixed);

        return view('livewire.storefront.landing-order', [
            'offers' => $this->offers(),
            'questions' => app(OrderQuestions::class),
            'quote' => $quote,
            'zone' => $zone,
            'fixed' => $fixed,
            'minAge' => $this->minAge(),
            'districts' => District::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'name_bn']),
            'thanas' => $this->districtId ? Thana::query()->where('district_id', $this->districtId)->where('is_active', true)->orderByDesc('is_metro')->orderBy('name')->get(['id', 'name', 'name_bn']) : collect(),
            'live' => $page->isLive(),
            'preorderMode' => (string) $page->setting('preorder_mode', 'off'),
            'advance' => PlaceOrder::preorderAdvance($lines->all(), $page),
            'payWith' => ($key = self::preferredGateway()) ? app(PaymentManager::class)->enabled()[$key]->label() : null,
        ]);
    }
}
