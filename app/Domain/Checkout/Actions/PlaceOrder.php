<?php

namespace App\Domain\Checkout\Actions;

use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Catalog\Models\BundleItem;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Checkout\GiftWrap;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Checkout\Models\OrderQuestion;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Credit\CustomerCredit;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\Models\Customer;
use App\Domain\Finance\Vat;
use App\Domain\Fraud\Models\RiskAssessment;
use App\Domain\Fraud\RiskDecision;
use App\Domain\Handover\Handover;
use App\Domain\Handover\Models\DiningTable;
use App\Domain\Handover\OpeningHours;
use App\Domain\Handover\TimeSlots;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderPlaced;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\Orders\OrderNumberGenerator;
use App\Domain\Orders\SalesCounter;
use App\Domain\Orders\StockAllocator;
use App\Domain\Payments\PaymentManager;
use App\Domain\Promotions\Models\CouponRedemption;
use App\Domain\Promotions\PricingEngine;
use App\Domain\Shipping\DeliveryCalculator;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use App\Domain\Tracking\Tracking;
use App\Domain\Wholesale\Wholesale;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PDOException;

/**
 * Turns a validated OrderRequest into an order. Safe against:
 *  - double submission (unique checkout_token → returns the first order),
 *  - price tampering (prices re-read from the catalog inside the transaction),
 *  - overselling (stock rows locked and checked by InventoryService),
 *  - partial failure (everything happens in one transaction).
 */
class PlaceOrder
{
    public function __construct(
        private DeliveryCalculator $delivery,
        private OrderNumberGenerator $numbers,
        private StockAllocator $stock,
        private SalesCounter $sales,
        private PricingEngine $pricing,
        private OrderQuestions $questions,
    ) {}

    /** @throws CheckoutException */
    public function handle(OrderRequest $request): Order
    {
        if ($existing = Order::query()->where('checkout_token', $request->checkoutToken)->first()) {
            return $existing;
        }

        $phone = Phone::normalize($request->phone) ?? throw new CheckoutException(__('Please enter a valid mobile number.'));
        if ($request->items === []) {
            throw new CheckoutException(__('Your cart is empty.'));
        }

        try {
            $order = DB::transaction(fn () => $this->create($request, $phone), attempts: 5);
        } catch (UniqueConstraintViolationException $e) {
            // Two identical submissions raced; the other one won.
            if ($existing = Order::query()->where('checkout_token', $request->checkoutToken)->first()) {
                return $existing;
            }
            throw $e;
        } catch (InsufficientStock $e) {
            $name = $e->product->name.($e->variant ? ' ('.$e->variant->title.')' : '');
            throw new CheckoutException($e->available > 0
                ? __('Only :count of “:name” left. Please reduce the quantity.', ['count' => $e->available, 'name' => $name])
                : __('Sorry, “:name” just went out of stock.', ['name' => $name]));
        } catch (PDOException $e) {
            // Very many orders in the same second and every retry lost its turn: nothing was saved.
            if (! app(ConcurrencyErrorDetector::class)->causedByConcurrencyError($e)) {
                throw $e;
            }
            report($e);
            throw new CheckoutException(__('The shop is very busy right now. Please press the order button again.'));
        }

        OrderPlaced::dispatch($order);

        // The shopper's own browser: later visits are matched to them for ads (never for staff orders).
        if ($request->createdBy === null) {
            Tracking::remember(['phone' => $order->shipping_phone, 'name' => $order->shipping_name, 'email' => $order->customer_email,
                'district_id' => $order->district_id, 'thana_id' => $order->thana_id, 'customer_id' => $order->customer_id]);
        }

        return $order;
    }

    private function create(OrderRequest $request, string $phone): Order
    {
        $this->lockProducts($request);

        // 1. Price every line from the catalog (fresh rows, inside the transaction).
        $lines = [];
        $staff = $request->createdBy !== null;
        $group = $staff ? Wholesale::forPhone($phone) : Wholesale::signedIn();
        foreach ($request->items as $item) {
            $product = Product::query()->with(['bundleItems.component', 'bundleItems.componentVariant'])->find($item['product_id']);
            $variant = $item['variant_id'] ? ProductVariant::query()->find($item['variant_id']) : null;
            $quantity = (int) $item['quantity'];

            if (! $product || $quantity < 1 || $quantity > Wholesale::most($staff)) {
                throw new CheckoutException(__('One of the products in your cart is no longer available.'));
            }
            $line = CartService::price($product, $variant, $quantity, null, $item['landing_page_id'] ?? $request->landingPageId, $item['answers'] ?? [], $group, $staff);
            if ($product->isSoldOutToday()) {
                throw new CheckoutException(__('Sorry, “:name” is sold out today.', ['name' => $product->name]));
            }
            if (! $line->purchasable) {
                throw new CheckoutException(__('“:name” is no longer available. Please remove it from your cart.', ['name' => $product->name]));
            }
            $this->checkAnswers($this->questions->forProduct($product), $item['answers'] ?? [], $request, $product->name);
            if ($product->isBooking()) {
                self::checkBooking($line, $item['answers']['booking'] ?? null, $staff);
            }
            $lines[] = $line;
        }
        $minAge = collect($lines)->max(fn (CartLine $l) => $l->product->minAge());
        if ($minAge !== null && ! $staff && ! $request->ageConfirmed) {
            throw new CheckoutException(__('Please confirm that you are at least :age years old.', ['age' => $minAge]));
        }
        $orderQuestions = $this->questions->forOrder();
        $this->checkAnswers($orderQuestions, $request->answers, $request);

        // 2. Customer (one record per phone number).
        $customer = Customer::lockByPhone($phone);
        if ($customer->is_blocked) {
            throw new CheckoutException(__('We could not place this order online. Please call us to order.'));
        }
        $customer->name = $customer->name ?: $request->name;
        if ($request->phoneVerified && ! $customer->phone_verified_at) {
            $customer->phone_verified_at = now();
        }
        // An email typed at checkout is not confirmed: never copy one that another shopper signs in with.
        if (! $customer->email && $request->email
            && ! Customer::query()->where('email', mb_strtolower(trim($request->email)))->whereNotNull('password')->whereKeyNot($customer->id)->exists()) {
            $customer->email = $request->email;
        }

        // 3. Delivery, offers and coupon — computed by the shared PricingEngine.
        $fixed = Handover::forLines($lines); // nothing to send: no address, whatever the form sent
        $handover = $fixed ?? $request->handover;
        if (! $fixed && ! Handover::allowed($handover)) {
            throw new CheckoutException(__('Collecting from the shop is not possible right now. Please choose delivery.'));
        }
        $delivers = $handover === Handover::DELIVERY;
        $table = $handover === Handover::TABLE ? DiningTable::query()->where('is_active', true)->find($request->tableId) : null;
        if ($handover === Handover::TABLE && ! $table) {
            throw new CheckoutException(__('Please scan the code on your table again.'));
        }
        $time = $request->slot !== null && ! $fixed ? TimeSlots::take($request->slot, $handover) : [];
        if ($time === [] && $request->createdBy === null && ! $fixed) {
            if (! TimeSlots::asapAllowed() && TimeSlots::enabled($handover)) {
                throw new CheckoutException(__('Please choose a time.'));
            }
            if (! OpeningHours::isOpen()) {
                throw new CheckoutException(OpeningHours::closedMessage());
            }
        }
        $district = $delivers && $request->districtId ? District::query()->find($request->districtId) : null;
        $thana = $district && $request->thanaId ? Thana::query()->where('district_id', $district->id)->find($request->thanaId) : null;
        $zone = $delivers ? $this->delivery->zoneFor($district?->id, $thana?->id) : null;
        $landingPage = $request->landingPageId ? LandingPage::query()->find($request->landingPageId) : null;
        $quote = $this->pricing->quote(collect($lines), $request->couponCode, $phone, $zone, $landingPage?->isLive() ? $landingPage : null, lockCoupon: true, gift: $request->gift, delivers: $delivers);

        if ($request->couponCode && $quote->couponError) {
            throw new CheckoutException($quote->couponError);
        }

        if ($request->gift && ! GiftWrap::enabled()) {
            throw new CheckoutException(__('Gift wrap is not available right now. Please look at the total and order again.'));
        }

        $subtotal = $quote->subtotal;
        $discount = $quote->discountTotal;
        // A staff member's own discount (staff orders only), on top of offers and coupons, never below zero.
        $staffDiscount = $request->createdBy !== null ? max(0, min($request->staffDiscount, $subtotal - $discount)) : 0;
        $discount += $staffDiscount;
        $deliveryCharge = $delivers ? ($request->deliveryChargeOverride ?? (int) $quote->deliveryCharge) : 0;

        // Pre-orders always wait for their advance payment (decided here, never by the browser).
        $advance = self::preorderAdvance($lines, $landingPage);
        if ($advance !== null && ! app(PaymentManager::class)->hasAdvanceMethod()) {
            throw new CheckoutException(__('Pre-orders need an advance payment, which this shop cannot take online yet. Please call us to pre-order.'));
        }

        // Cash on delivery switched off (Admin → Settings → Payments): an order placed by a shopper
        // must wait for online payment, whatever the form sent. Orders created by staff are not affected.
        $needsOnlinePayment = $request->awaitingPayment;
        if ($request->createdBy === null && $request->paymentMethod === 'cod' && ! app(PaymentManager::class)->codEnabled()) {
            if (! app(PaymentManager::class)->hasAdvanceMethod()) {
                throw new CheckoutException(__('We could not place this order online. Please call us to order.'));
            }
            $needsOnlinePayment = true;
        }

        // Sent online: paid first, except by staff and when it is free.
        if ($handover === Handover::ONLINE && ! $staff && $request->paymentMethod !== Order::ACCOUNT) {
            $needsOnlinePayment = $subtotal - $discount + $quote->giftCharge > 0;
            if ($needsOnlinePayment && ! app(PaymentManager::class)->hasAdvanceMethod()) {
                throw new CheckoutException(__('This has to be paid online, which this shop cannot take yet. Please call us to order.'));
            }
        }

        // On account: only an approved customer, within their limit, and in the shop only when it is really them.
        if ($request->paymentMethod === Order::ACCOUNT) {
            if (! $staff && app(CustomerAccounts::class)->current()?->id !== $customer->id) {
                throw new CheckoutException(__('To buy on your account, use the mobile number you signed in with.'));
            }
            if ($advance !== null) {
                throw new CheckoutException(__('Pre-orders cannot be bought on account.'));
            }
            try {
                CustomerCredit::check($customer, $subtotal - $discount + $deliveryCharge + $quote->giftCharge);
            } catch (InvalidArgumentException $e) {
                throw new CheckoutException($e->getMessage());
            }
            $needsOnlinePayment = false;
        }

        // Risky orders are kept, but on hold for a confirmation call / review.
        $awaitsPayment = $advance !== null || $needsOnlinePayment;
        $hold = $awaitsPayment
            || ($request->riskDecision !== null && (RiskDecision::tryFrom($request->riskDecision)?->holdsOrder() ?? false));
        $initialStatus = match (true) {
            $awaitsPayment => OrderStatus::PaymentPending,
            $hold => OrderStatus::OnHold,
            default => OrderStatus::Pending,
        };

        // 4. Order + items.
        $order = new Order;
        $order->forceFill([
            'order_number' => $this->numbers->generate(),
            'tracking_key' => $this->numbers->trackingKey(),
            'checkout_token' => $request->checkoutToken,
            'customer_id' => $customer->id,
            'status' => $initialStatus,
            'risk_score' => $request->riskScore,
            'risk_decision' => $request->riskDecision,
            'is_preorder' => $advance !== null,
            'advance_percent' => $advance,
            'payment_status' => 'unpaid',
            'payment_method' => $request->paymentMethod,
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'staff_discount' => $staffDiscount,
            'staff_discount_by' => $staffDiscount > 0 ? $request->createdBy : null,
            'applied_discounts' => $quote->discounts ?: null,
            'coupon_code' => $quote->coupon?->code,
            'delivery_charge' => $deliveryCharge,
            'is_gift' => $request->gift,
            'gift_charge' => $quote->giftCharge,
            'charges_vat_rate' => Vat::chargesRate(),
            'gift_message' => $request->gift ? GiftWrap::message($request->giftMessage) : null,
            'total' => $subtotal - $discount + $deliveryCharge + $quote->giftCharge,
            'shipping_name' => $request->name,
            'shipping_phone' => $phone,
            'shipping_address' => $delivers ? $request->address : '',
            'district_id' => $district?->id,
            'thana_id' => $thana?->id,
            'district_name' => $district?->name,
            'thana_name' => $thana?->name,
            'delivery_zone_id' => $zone?->id,
            'billing_address' => $request->billing,
            'customer_email' => $request->email,
            'customer_note' => $request->note,
            'answers' => OrderQuestions::copy($orderQuestions, $request->answers),
            'source' => $request->source,
            'handover' => $handover,
            'min_age' => $minAge,
            'dining_table_id' => $table?->id,
            'table_name' => $table?->name,
            'landing_page_id' => $request->landingPageId,
            'tracking_context' => $request->trackingContext ?: null,
            'created_by' => $request->createdBy,
            'placed_at' => now(),
        ] + $time)->save();

        foreach ($lines as $line) {
            (new OrderItem)->forceFill(['order_id' => $order->id] + self::itemAttributes($line))->save();
        }

        // 5. Stock (throws InsufficientStock → whole transaction rolls back).
        //    Pre-ordered units may take stock below zero: they are owed to the customer.
        //    That holds only for the pre-order lines themselves (or every line of a landing page
        //    that is in pre-order mode). A normal product in the same order still needs real stock.
        $landingPreorder = $landingPage !== null && $landingPage->setting('preorder_mode') === Product::PREORDER_OPEN;
        $preorderProductIds = array_values(array_unique(array_map(
            fn (CartLine $l) => (int) $l->product->id,
            array_filter($lines, fn (CartLine $l) => $l->product->isPreorder()),
        )));
        $this->stock->deduct($order, allowBelowZero: $landingPreorder, belowZeroProductIds: $preorderProductIds);

        // Coupon usage (the coupon row is locked by the quote above).
        if ($quote->coupon) {
            (new CouponRedemption)->forceFill([
                'coupon_id' => $quote->coupon->id,
                'order_id' => $order->id,
                'phone' => $phone,
                'discount_amount' => (int) collect($quote->discounts)->where('coupon_id', $quote->coupon->id)->sum('amount'),
            ])->save();
            $quote->coupon->increment('used_count');
        }

        // 6. History, counters, incomplete checkout conversion.
        (new OrderStatusHistory)->forceFill([
            'order_id' => $order->id,
            'from_status' => null,
            'to_status' => $initialStatus,
            'user_id' => $request->createdBy,
            'note' => ($request->createdBy ? 'Order created by staff' : 'Order placed by customer')
                .($staffDiscount > 0 ? ' — staff discount '.Money::format($staffDiscount) : '')
                .($advance !== null ? ' — pre-order, waiting for the '.$advance.'% advance' : '')
                .($advance === null && $needsOnlinePayment ? ' — waiting for online payment' : '')
                .($hold && $advance === null && ! $needsOnlinePayment ? ' — held: '.RiskDecision::from((string) $request->riskDecision)->label().' (risk score '.$request->riskScore.')' : ''),
        ])->save();

        if ($request->riskAssessmentId) {
            RiskAssessment::query()->whereKey($request->riskAssessmentId)->update(['order_id' => $order->id]);
        }

        $customer->orders_count++;
        $customer->last_order_at = now();
        $customer->save();

        $this->sales->add($order);

        // The checkout becomes this order. It counts as "recovered" only when the
        // customer had left it first (abandoned, idle for hours or contacted by staff).
        $sessions = fn () => CheckoutSession::query()
            ->where('phone', $phone)
            ->whereIn('status', CheckoutSession::UNORDERED_STATUSES)
            ->when($request->cartToken, fn ($q) => $q->where('cart_token', $request->cartToken));
        $sessions()->left()->update(['status' => 'converted', 'order_id' => $order->id, 'recovered_at' => now(), 'updated_at' => now()]);
        $sessions()->update(['status' => 'converted', 'order_id' => $order->id, 'updated_at' => now()]);

        return $order;
    }

    /**
     * The product row is locked, so nobody else takes the last place now. Staff may leave the time open and set it later.
     *
     * @throws CheckoutException
     */
    private static function checkBooking(CartLine $line, mixed $key, bool $staff): void
    {
        if ($staff && ($key === null || $key === '')) {
            return;
        }
        if (! $line->booking) {
            throw new CheckoutException($line->name().': '.($key ? __('This time can no longer be chosen. Please pick another one.') : __('Please choose a time.')));
        }
        if ($line->booking['left'] < $line->quantity) {
            throw new CheckoutException($line->name().': '.($line->booking['left'] > 0 ? __('Only :count places are left at this time.', ['count' => $line->booking['left']]) : __('This time is full. Please pick another one.')));
        }
    }

    /**
     * Shoppers must answer required questions; staff may leave them empty and ask later.
     *
     * @param  Collection<int, OrderQuestion>  $questions
     * @param  array<int|string, mixed>  $input
     */
    private function checkAnswers(Collection $questions, array $input, OrderRequest $request, ?string $productName = null): void
    {
        $errors = OrderQuestions::check($questions, $input, enforce: $request->createdBy === null)['errors'];
        if ($errors !== []) {
            throw new CheckoutException(($productName !== null ? $productName.': ' : '').reset($errors));
        }
    }

    /** What one unit costs the shop today, or null when it is not filled in. Never shown to customers. */
    private static function costPrice(CartLine $line): ?int
    {
        $own = $line->variant->cost_price ?? $line->product->cost_price;
        if ($own !== null || $line->product->bundleItems->isEmpty()) {
            return $own;
        }
        // A bundle without its own cost costs what its parts cost, when all of them are known.
        $parts = $line->product->bundleItems->map(fn ($b) => ($cost = $b->componentVariant->cost_price ?? $b->component?->cost_price) === null ? null : $cost * $b->quantity);

        return $parts->contains(null) ? null : (int) $parts->sum();
    }

    /**
     * Orders for the same product wait for each other from the first step. The rows are always
     * locked in the same order (products by id, then customer, then coupon), so orders placed at
     * the same moment queue up instead of blocking each other.
     */
    private function lockProducts(OrderRequest $request): void
    {
        $ids = array_map(fn (array $item) => (int) $item['product_id'], $request->items);
        $components = BundleItem::query()->whereIn('bundle_product_id', $ids)->pluck('component_product_id')->all();

        Product::query()->withTrashed()->whereKey(array_unique([...$ids, ...$components]))->orderBy('id')->lockForUpdate()->pluck('id');
    }

    /**
     * Snapshot of a priced line for an order item (name and price are copied,
     * so later catalog edits never change the order). Also used when editing an order.
     *
     * @return array<string, mixed>
     */
    public static function itemAttributes(CartLine $line): array
    {
        $components = null;
        if ($line->product->isBundle() && $line->product->bundle_stock_mode === 'components') {
            $components = $line->product->bundleItems->map(fn ($b) => [
                'product_id' => $b->component_product_id,
                'variant_id' => $b->component_variant_id,
                'name' => $b->component?->name.($b->componentVariant ? ' ('.$b->componentVariant->title.')' : ''),
                'quantity' => $b->quantity,
            ])->all();
        }

        return [
            'product_id' => $line->product->id,
            'product_variant_id' => $line->variant?->id,
            'name' => $line->product->name,
            'variant_title' => $line->variant?->title,
            'sku' => $line->variant->sku ?? $line->product->sku,
            'unit_price' => $line->unitPrice,
            'cost_price' => self::costPrice($line),
            'quantity' => $line->quantity,
            'discount_amount' => 0,
            'line_total' => $line->total(),
            'bundle_components' => $components,
            'answers' => $line->answers,
            'warranty_months' => $line->product->warranty_months,
            'vat_rate' => Vat::rateFor($line->product),
            'booking_time_id' => $line->booking['booking_time_id'] ?? null,
            'booked_from' => $line->booking['booked_from'] ?? null,
            'booked_until' => $line->booking['booked_until'] ?? null,
        ];
    }

    /**
     * Advance a pre-order asks for (50 or 100), or null when this is not a pre-order.
     * A landing page set to "pre-order" decides for its own orders; otherwise the highest
     * advance of the pre-order products in the order.
     *
     * @param  array<int, CartLine>  $lines
     */
    public static function preorderAdvance(array $lines, ?LandingPage $landingPage = null): ?int
    {
        if ($landingPage && $landingPage->setting('preorder_mode') === Product::PREORDER_OPEN) {
            $percent = (int) $landingPage->setting('preorder_advance_percent', 100);

            return in_array($percent, Product::ADVANCE_CHOICES, true) ? $percent : 100;
        }
        $percents = array_map(fn (CartLine $l) => $l->product->advancePercent(), array_filter($lines, fn (CartLine $l) => $l->product->isPreorder()));

        return $percents === [] ? null : max($percents);
    }
}
