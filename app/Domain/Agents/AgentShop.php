<?php

namespace App\Domain\Agents;

use App\Domain\Bookings\Bookings;
use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Checkout\Models\OrderQuestion;
use App\Domain\Checkout\OrderLimits;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Fraud\OtpException;
use App\Domain\Fraud\OtpService;
use App\Domain\Fraud\RiskEngine;
use App\Domain\Handover\Handover;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\PaymentManager;
use App\Domain\Promotions\PricingEngine;
use App\Domain\Promotions\Quote;
use App\Domain\Shipping\DeliveryCalculator;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use App\Http\Controllers\Storefront\SearchController;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * What an AI agent can do in the shop for a person: look at products, ask what an order
 * would cost, and place a cash-on-delivery order. Used by the ordering API and the MCP
 * endpoint (App\Http\Controllers\Agents), so both always behave the same.
 *
 * Safety (the same rules as the checkout page, nothing is trusted from the agent):
 *  - prices, discounts, delivery charge, stock and totals come from the server (PlaceOrder),
 *  - the same fraud check runs; when it asks for an SMS code the person must read the code
 *    to their agent, and when it does not allow cash on delivery no order is made
 *    (pre-orders neither: they need an advance payment on the website),
 *  - the same order limits per connection and per mobile number apply,
 *  - the order is saved as "from an AI agent" and waits for the shop's confirmation call like
 *    any other order.
 *
 * Every method answers with [HTTP status, data].
 */
class AgentShop
{
    /** Agents place cash-on-delivery orders; a phone verified by SMS code stays verified this long. */
    private const VERIFIED_MINUTES = 120;

    public function __construct(
        private DeliveryCalculator $delivery,
        private PricingEngine $pricing,
        private RiskEngine $risk,
        private OtpService $otp,
        private PlaceOrder $placeOrder,
        private PaymentManager $payments,
    ) {}

    /** Is the agent door open? Off in Settings → Website & domain, and while the shop is closed. */
    public static function enabled(): bool
    {
        return (bool) settings('agents.enabled', true) && (bool) settings('shop.open', true);
    }

    public static function ordersEnabled(): bool
    {
        return self::enabled() && (bool) settings('agents.orders_enabled', true);
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    public function info(): array
    {
        return [200, [
            'shop' => (string) settings('business.name', config('app.name')),
            'about' => (string) settings('business.tagline', ''),
            'url' => url('/'),
            'phone' => settings('business.phone'),
            'country' => (string) config('ecom.business.country'),
            'currency' => Money::currency(),
            'payment' => $this->payments->codEnabled() ? 'Cash on delivery: the customer pays the delivery person.' : 'Online payment on the shop website.',
            'ordering' => self::ordersEnabled()
                ? 'An agent may place a cash-on-delivery order for a real person who asked for it. Read the final total to the person and get their yes first. The shop may phone the customer to confirm before sending the parcel.'
                : 'Ordering through this API is switched off. Send the person to the product page to order.',
            // The shop's own questions for every order: send the answers as "answers": {"<id>": "..."}.
            'order_questions' => self::questions(app(OrderQuestions::class)->forOrder()),
            'links' => [
                'products' => route('agent.products'),
                'delivery_areas' => route('agent.areas'),
                'quote' => route('agent.quote'),
                'orders' => route('agent.orders'),
                'verify_phone' => route('agent.verify'),
                'openapi' => route('agent.openapi'),
                'mcp' => route('agent.mcp'),
            ],
        ]];
    }

    /**
     * @param  array<string, mixed>  $in  q, category, page
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function products(array $in): array
    {
        $q = Str::limit(trim((string) ($in['q'] ?? '')), 100, '');
        $category = trim((string) ($in['category'] ?? ''));
        $page = max(1, min(500, (int) ($in['page'] ?? 1)));

        $query = $q !== '' ? SearchController::query($q) : Product::query()->visible()->orderByDesc('sold_count');
        if ($category !== '') {
            $query->whereHas('categories', fn ($c) => $c->where('slug', $category)->where('is_active', true));
        }
        $found = $query->with(['primaryImage', 'categories:id,name,slug', 'variants' => fn ($v) => $v->where('is_active', true)])
            ->paginate(20, ['*'], 'page', $page);

        return [200, [
            'query' => $q,
            'page' => $found->currentPage(),
            'pages' => $found->lastPage(),
            'total' => $found->total(),
            'products' => collect($found->items())->map(fn (Product $p) => $this->product($p, false))->all(),
            'categories' => $page === 1 && $q === '' ? Category::query()->active()->ordered()->get(['name', 'slug'])->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug])->all() : null,
        ]];
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    public function show(string $slug): array
    {
        $product = Product::query()->visible()->where('slug', $slug)
            ->with(['images', 'primaryImage', 'categories:id,name,slug', 'variants' => fn ($v) => $v->where('is_active', true)])->first();

        return $product ? [200, $this->product($product, true)] : [404, ['error' => 'not_found', 'message' => 'No product with this slug.']];
    }

    /**
     * Districts (and the thanas of one district) with the ids an order needs.
     *
     * @param  array<string, mixed>  $in  district_id (optional)
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function areas(array $in): array
    {
        $districtId = (int) ($in['district_id'] ?? 0);
        if ($districtId > 0) {
            return [200, ['district_id' => $districtId, 'thanas' => Thana::query()->where('district_id', $districtId)->where('is_active', true)->orderBy('name')
                ->get(['id', 'name', 'name_bn'])->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'name_bn' => $t->name_bn])->all()]];
        }

        return [200, [
            'district_required' => settings('checkout.require_district', true) && District::inUse(),
            'thana_required' => settings('checkout.require_thana', false) && District::inUse(),
            'districts' => District::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'name_bn'])
                ->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'name_bn' => $d->name_bn])->all(),
        ]];
    }

    /**
     * What an order would cost. Saves nothing.
     *
     * @param  array<string, mixed>  $in  items, district_id, thana_id
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function quote(array $in): array
    {
        $lines = $this->lines((array) ($in['items'] ?? []));
        if (is_string($lines)) {
            return [422, ['error' => 'invalid_items', 'message' => $lines]];
        }
        $quote = $this->price($lines, isset($in['district_id']) ? (int) $in['district_id'] : null, isset($in['thana_id']) ? (int) $in['thana_id'] : null);

        return [200, $this->totals($quote) + ['note' => $quote->deliveryCharge === null ? 'Send district_id to get the delivery charge.' : null]];
    }

    /**
     * Place a cash-on-delivery order for a person.
     *
     * @param  array<string, mixed>  $in  items, customer{name, phone, address, district_id, thana_id, email, note}, customer_confirmed
     * @param  array{name: string, via: string}  $agent
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function order(array $in, array $agent, Request $request, ?string $idempotencyKey): array
    {
        if (! self::ordersEnabled()) {
            return [403, ['error' => 'ordering_off', 'message' => 'This shop does not take orders from agents. Send the person to the product page.', 'shop_url' => url('/')]];
        }
        $ip = (string) $request->ip();
        if (RateLimiter::tooManyAttempts('agent-order:'.$ip, 6) || OrderLimits::ipLimitReached($ip)) {
            return [429, ['error' => 'too_many_orders', 'message' => OrderLimits::message()]];
        }
        RateLimiter::hit('agent-order:'.$ip, 60);

        $customer = (array) ($in['customer'] ?? []);
        $requireDistrict = settings('checkout.require_district', true) && District::inUse();
        $requireThana = settings('checkout.require_thana', false) && District::inUse();
        $validator = Validator::make(['customer' => $customer, 'customer_confirmed' => $in['customer_confirmed'] ?? null], [
            'customer.name' => ['required', 'string', 'min:2', 'max:120'],
            'customer.phone' => ['required', 'string', fn ($attr, $value, $fail) => Phone::isValid($value) ? null : $fail('A valid phone number is needed.')],
            'customer.address' => ['required', 'string', 'min:5', 'max:500'],
            'customer.district_id' => [$requireDistrict ? 'required' : 'nullable', 'integer'],
            'customer.thana_id' => [$requireThana ? 'required' : 'nullable', 'integer'],
            'customer.email' => ['nullable', 'email:rfc', 'max:190'],
            'customer.note' => ['nullable', 'string', 'max:500'],
            'customer_confirmed' => ['accepted'],
        ], ['customer_confirmed.accepted' => 'Set customer_confirmed to true only after the person has seen the products and the total and said yes.']);
        if ($validator->fails()) {
            return [422, ['error' => 'invalid_order', 'message' => $validator->errors()->first(), 'fields' => $validator->errors()->toArray()]];
        }

        $districtId = isset($customer['district_id']) ? (int) $customer['district_id'] : null;
        $thanaId = isset($customer['thana_id']) ? (int) $customer['thana_id'] : null;
        if ($districtId && ! District::query()->where('is_active', true)->whereKey($districtId)->exists()) {
            return [422, ['error' => 'invalid_order', 'message' => 'Unknown district_id. Get the list from the delivery areas.']];
        }
        if ($thanaId && ! Thana::query()->where('is_active', true)->where('district_id', $districtId)->whereKey($thanaId)->exists()) {
            return [422, ['error' => 'invalid_order', 'message' => 'Unknown thana_id for this district.']];
        }

        $lines = $this->lines((array) ($in['items'] ?? []));
        if (is_string($lines)) {
            return [422, ['error' => 'invalid_items', 'message' => $lines]];
        }
        if (Handover::forLines($lines) === Handover::ONLINE) {
            return [409, ['error' => 'payment_required', 'message' => 'This is sent online after payment. The person has to order and pay on the website.', 'shop_url' => url('/')]];
        }
        if (PlaceOrder::preorderAdvance($lines) !== null) {
            return [409, ['error' => 'payment_required', 'message' => 'This is a pre-order and needs an advance payment. The person has to order and pay on the website.', 'shop_url' => url('/')]];
        }
        $age = collect($lines)->max(fn (CartLine $l) => $l->product->minAge());
        if ($age && ($in['age_confirmed'] ?? null) !== true) {
            return [422, ['error' => 'age_needed', 'message' => 'Ask the person whether they are at least '.$age.' years old. Send age_confirmed: true only when they say yes.']];
        }
        $orderAnswers = (array) ($in['answers'] ?? []);
        $own = app(OrderQuestions::class);
        $wrong = OrderQuestions::check($own->forOrder(), $orderAnswers)['errors'];
        foreach ($lines as $line) {
            $wrong += OrderQuestions::check($own->forProduct($line->product), $line->answerInput)['errors'];
        }
        if ($wrong !== []) {
            return [422, ['error' => 'answers_needed', 'message' => 'Ask the person and send the answers by question id: '.implode(' ', $wrong), 'questions' => $wrong]];
        }
        $phone = (string) Phone::normalize((string) $customer['phone']);
        $token = self::token($idempotencyKey, $phone);
        if ($existing = Order::query()->where('checkout_token', $token)->first()) {
            return [200, $this->placed($existing) + ['repeated' => true]];
        }
        if (OrderLimits::phoneLimitReached($phone, $token)) {
            return [429, ['error' => 'too_many_orders', 'message' => OrderLimits::message()]];
        }

        $subtotal = (int) collect($lines)->sum(fn (CartLine $l) => $l->total());
        $min = (int) settings('checkout.min_order_amount', 0);
        if ($min > 0 && $subtotal < $min) {
            return [422, ['error' => 'below_minimum', 'message' => 'The minimum order amount is '.round($min / 100, 2).' '.Money::currency().'.']];
        }
        if (! $this->payments->codEnabled()) {
            return [409, ['error' => 'payment_required', 'message' => 'This shop takes online payment only. The person has to order on the website.', 'shop_url' => url('/')]];
        }

        // The same fraud check as the checkout page.
        $risk = $this->risk->assess($phone, $subtotal, $ip);
        $verified = (bool) Cache::get(self::verifiedKey($phone));
        if ($risk->decision->needsOtp() && ! $verified) {
            try {
                $demoCode = $this->otp->send($phone, 'checkout');
            } catch (OtpException $e) {
                return [429, ['error' => 'verification_failed', 'message' => $e->getMessage()]];
            }

            return [202, array_filter([
                'status' => 'verification_required',
                'message' => 'A 6-digit code was sent by SMS to the customer\'s phone. Ask the person for the code, send it to verify_phone, then send this same order again.',
                'verify_url' => route('agent.verify'),
                'demo_code' => $demoCode, // demo shops only: no SMS is sent
            ])];
        }
        if ($risk->decision->needsPayment()) {
            return [409, ['error' => 'payment_required', 'message' => 'Cash on delivery is not available for this mobile number. The person has to order and pay on the website, or call the shop.', 'shop_url' => url('/'), 'phone' => settings('business.phone')]];
        }
        if (! OrderLimits::reserveForIp($ip)) {
            return [429, ['error' => 'too_many_orders', 'message' => OrderLimits::message()]];
        }

        try {
            $order = $this->placeOrder->handle(new OrderRequest(
                checkoutToken: $token,
                items: collect($lines)->map(fn (CartLine $l) => ['product_id' => $l->product->id, 'variant_id' => $l->variant?->id, 'quantity' => $l->quantity, 'answers' => $l->answerInput])->values()->all(),
                answers: $orderAnswers,
                name: trim((string) $customer['name']),
                phone: $phone,
                address: trim((string) $customer['address']),
                districtId: $districtId,
                thanaId: $thanaId,
                email: filled($customer['email'] ?? null) ? trim((string) $customer['email']) : null,
                note: filled($customer['note'] ?? null) ? trim((string) $customer['note']) : null,
                paymentMethod: 'cod',
                source: 'agent',
                // No browser behind this order: only who placed it is kept (shown in Admin → Orders).
                trackingContext: ['agent' => $agent],
                riskScore: $risk->score,
                riskDecision: $risk->decision->value,
                riskAssessmentId: $risk->assessmentId,
                phoneVerified: $verified,
                ageConfirmed: $age !== null,
            ));
        } catch (CheckoutException $e) {
            OrderLimits::releaseForIp($ip);

            return [422, ['error' => 'order_refused', 'message' => $e->getMessage()]];
        }

        return [201, $this->placed($order)];
    }

    /**
     * The person read the SMS code to their agent.
     *
     * @param  array<string, mixed>  $in  phone, code
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function verify(array $in, Request $request): array
    {
        $key = 'agent-verify:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return [429, ['error' => 'too_many_attempts', 'message' => 'Too many attempts. Wait a few minutes.']];
        }
        RateLimiter::hit($key, 600);

        $phone = Phone::normalize((string) ($in['phone'] ?? ''));
        $code = (string) ($in['code'] ?? '');
        if (! $phone || ! preg_match('/^\d{6}$/', $code)) {
            return [422, ['error' => 'invalid_code', 'message' => 'Send the phone number and the 6-digit code.']];
        }
        try {
            $this->otp->verify($phone, $code, 'checkout');
        } catch (OtpException $e) {
            return [422, ['error' => 'invalid_code', 'message' => $e->getMessage()]];
        }
        Cache::put(self::verifiedKey($phone), true, now()->addMinutes(self::VERIFIED_MINUTES));

        return [200, ['status' => 'verified', 'message' => 'Phone verified. Send the order again now.']];
    }

    // ---- helpers ---------------------------------------------------------------

    /**
     * Order lines priced by the server from the agent's item list.
     *
     * @param  array<int, mixed>  $items  each: product (slug), variant_id, quantity
     * @return list<CartLine>|string the lines, or what is wrong in plain words
     */
    private function lines(array $items): array|string
    {
        if ($items === [] || count($items) > 30) {
            return 'Send between 1 and 30 items: [{"product": "<slug>", "quantity": 1}].';
        }
        $lines = [];
        foreach ($items as $item) {
            $item = (array) $item;
            $slug = (string) ($item['product'] ?? $item['slug'] ?? '');
            $quantity = (int) ($item['quantity'] ?? 1);
            $product = $slug !== '' ? Product::query()->visible()->where('slug', $slug)->with(['bundleItems.component', 'bundleItems.componentVariant'])->first() : null;
            if (! $product) {
                return 'Unknown product "'.Str::limit($slug, 80).'". Use the slug from the product list.';
            }
            if ($quantity < 1 || $quantity > CartService::MAX_QUANTITY) {
                return 'Quantity for "'.$product->slug.'" must be between 1 and '.CartService::MAX_QUANTITY.'.';
            }
            $variant = ! empty($item['variant_id']) ? ProductVariant::query()->where('product_id', $product->id)->where('is_active', true)->find((int) $item['variant_id']) : null;
            if ($product->isVariable() && ! $variant) {
                return '"'.$product->slug.'" has options: send one of its variant_id values.';
            }
            $line = CartService::price($product, $product->isVariable() ? $variant : null, $quantity, answers: is_array($item['answers'] ?? null) ? $item['answers'] : []);
            if (! $line->purchasable) {
                return '"'.$product->slug.'" cannot be ordered right now.';
            }
            if (! $line->hasEnoughStock()) {
                return $line->available > 0 ? 'Only '.$line->available.' of "'.$product->slug.'" left.' : '"'.$product->slug.'" is out of stock.';
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /** @param  list<CartLine>  $lines */
    private function price(array $lines, ?int $districtId, ?int $thanaId, ?string $phone = null): Quote
    {
        $zone = $districtId || $thanaId || ! District::inUse() ? $this->delivery->zoneFor($districtId, $thanaId) : null;

        return $this->pricing->quote(collect($lines), null, $phone, $zone, null);
    }

    /** @return array<string, mixed> prices in the shop currency */
    private function totals(Quote $quote): array
    {
        return [
            'currency' => Money::currency(),
            'items' => $quote->lines->map(fn (CartLine $l) => ['product' => $l->product->slug, 'name' => $l->name(), 'variant' => $l->variantTitle(), 'quantity' => $l->quantity, 'unit_price' => self::taka($l->unitPrice), 'line_total' => self::taka($l->total())])->values()->all(),
            'subtotal' => self::taka($quote->subtotal),
            'discount' => self::taka($quote->discountTotal),
            'delivery_charge' => $quote->deliveryCharge === null ? null : self::taka($quote->deliveryCharge),
            'total' => self::taka($quote->total()),
            'payment' => ($advance = PlaceOrder::preorderAdvance($quote->lines->all())) === null
                ? 'Cash on delivery'
                : 'Pre-order: '.$advance.'% of the total is paid in advance on the shop website. It cannot be ordered through an agent.',
        ];
    }

    /** @return array<string, mixed> */
    private function placed(Order $order): array
    {
        $order->loadMissing('items');

        return [
            'status' => 'placed',
            'order_number' => $order->order_number,
            'currency' => Money::currency(),
            'items' => $order->items->map(fn ($i) => ['name' => $i->name, 'variant' => $i->variant_title, 'quantity' => $i->quantity, 'unit_price' => self::taka($i->unit_price)])->values()->all(),
            'subtotal' => self::taka((int) $order->subtotal),
            'delivery_charge' => self::taka((int) $order->delivery_charge),
            'total' => self::taka((int) $order->total),
            'payment' => 'Cash on delivery',
            'order_page' => route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]),
            'message' => 'Order received. The shop may phone the customer to confirm before sending it. Give the person the order number.',
        ];
    }

    /** @return array<string, mixed> */
    private function product(Product $p, bool $full): array
    {
        [$min, $max] = $p->priceRange();
        $variants = $p->isVariable() ? $p->variants->map(fn (ProductVariant $v) => [
            'variant_id' => $v->id, 'title' => $v->title, 'price' => self::taka((int) $v->price),
            'compare_at_price' => $v->compare_at_price > $v->price ? self::taka((int) $v->compare_at_price) : null,
            'in_stock' => $p->hasVariantInStock($v),
        ])->values()->all() : [];

        $text = fn (?string $html, int $limit) => Str::limit(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $html))), $limit);

        return array_filter([
            'product' => $p->slug,
            'name' => $p->name,
            'brand' => $p->brand ?: null,
            'url' => $p->url(),
            'currency' => Money::currency(),
            'price' => self::taka($min),
            'price_to' => $max > $min ? self::taka($max) : null,
            'compare_at_price' => ! $p->isVariable() && $p->compare_at_price > $p->price ? self::taka((int) $p->compare_at_price) : null,
            'in_stock' => $p->inStock(),
            'preorder' => $p->isPreorder() ? 'Pre-order: '.$p->advancePercent().'% is paid in advance. The person has to order on the website.' : null,
            'summary' => $text($p->short_description, 400) ?: null,
            'description' => $full ? ($text($p->description, 6000) ?: null) : null,
            'details' => $full ? ($p->detailRows() ?: null) : null,
            'image' => ($full ? $p->images->first() : $p->primaryImage)?->url('large'),
            'categories' => $p->categories->map(fn ($c) => $c->name)->values()->all() ?: null,
            'rating' => $p->review_count > 0 ? round($p->rating_avg / 100, 1) : null,
            'review_count' => $p->review_count > 0 ? (int) $p->review_count : null,
            'questions' => $full ? (self::questions(app(OrderQuestions::class)->forProduct($p)) ?: null) : null,
            'min_age' => $p->minAge(),
            'sent_online' => $p->isOnline() ?: null,
            // Send the key of the chosen time as answers.booking of this item.
            'booking_times' => $full && $p->isBooking() ? collect(Bookings::choices($p))->flatMap(fn (array $times, string $day) => collect($times)->filter(fn (array $t) => $t['left'] > 0)->map(fn (array $t, string $key) => ['booking' => $key, 'time' => $day.', '.$t['label'], 'places_left' => $t['left']])->values())->take(100)->all() : null,
            'needs_variant' => $p->isVariable() ?: null,
            'variants' => $variants ?: null,
        ], fn ($v) => $v !== null);
    }

    /**
     * @param  Collection<int, OrderQuestion>  $questions
     * @return list<array<string, mixed>>
     */
    private static function questions(Collection $questions): array
    {
        return $questions->map(fn (OrderQuestion $q) => array_filter([
            'id' => $q->id, 'question' => $q->label, 'help' => $q->help, 'required' => $q->is_required,
            'answer' => match ($q->kind) {
                'choice' => 'one of choices', 'multi' => 'a list of choices'.($q->max_choices ? ' (at most '.$q->max_choices.')' : ''), 'yesno' => 'yes or no', 'date' => 'YYYY-MM-DD', default => 'text',
            },
            'choices' => in_array($q->kind, OrderQuestion::LISTS, true) ? $q->choices : null,
            // Added to the price of each unit.
            'choice_prices' => ($priced = array_filter(array_combine($q->choices ?? [], array_map($q->priceOf(...), $q->choices ?? [])))) ? array_map(self::taka(...), $priced) : null,
        ], fn ($v) => $v !== null))->values()->all();
    }

    private static function taka(int $poisha): float
    {
        return round($poisha / 100, 2);
    }

    private static function verifiedKey(string $phone): string
    {
        return 'agent-otp-verified:'.$phone;
    }

    /** One order per "Idempotency-Key" and phone: sending the same request twice never orders twice. */
    private static function token(?string $idempotencyKey, string $phone): string
    {
        $key = trim((string) $idempotencyKey);
        if ($key === '') {
            return (string) Str::uuid();
        }
        $h = md5('agent|'.$phone.'|'.mb_substr($key, 0, 200));

        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-a'.substr($h, 17, 3).'-'.substr($h, 20, 12);
    }
}
