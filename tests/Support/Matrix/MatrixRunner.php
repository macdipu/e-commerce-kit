<?php

namespace Tests\Support\Matrix;

use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Customers\Models\Customer;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Orders\Events\OrderPlaced;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Payments\PaymentManager;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\Models\CouponRedemption;
use App\Domain\Promotions\Models\Promotion;
use App\Domain\Promotions\PricingEngine;
use App\Domain\Promotions\Quote;
use App\Domain\Shipping\Models\DeliveryZone;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Throwable;

/**
 * Places one order per combination with the real checkout code (PlaceOrder and
 * PricingEngine, nothing replaced) and checks the money, delivery, coupon and stock
 * rules that must always hold. Every combination runs inside its own database
 * transaction that is rolled back afterwards, so nothing is left behind.
 *
 * Needs the Bangladesh locations (Database\Seeders\LocationSeeder) in the database.
 */
final class MatrixRunner
{
    /** Catalog prices used by the fixtures, in poisha. */
    private const SIMPLE_PRICE = 50000;

    private const VARIANT_PRICE = 45000;

    private const BUNDLE_PRICE = 90000;

    private const SECOND_LINE_PRICE = 30000;

    private const FIXED_DELIVERY = 9000;

    private const LANDING_DISCOUNT = 7000;

    private const COMBO_SAVING = 5000;

    private int $dhakaId;

    private int $outsideId;

    private int $mirpurId;

    private int $savarId;

    private Randomizer $random;

    /** Combinations that ended in an order / were refused, since this runner was made. */
    public int $placed = 0;

    public int $refused = 0;

    public function __construct(int $seed = 1)
    {
        $this->random = new Randomizer(new Mt19937($seed));
        $this->dhakaId = (int) District::query()->where('name', 'Dhaka')->value('id');
        $this->outsideId = (int) District::query()->where('name', 'Rajshahi')->value('id');
        $this->mirpurId = (int) Thana::query()->where('district_id', $this->dhakaId)->where('name', 'Mirpur')->value('id');
        $this->savarId = (int) Thana::query()->where('district_id', $this->dhakaId)->where('name', 'Savar')->value('id');
        if (! $this->dhakaId || ! $this->outsideId || ! $this->mirpurId || ! $this->savarId) {
            throw new \RuntimeException('Locations are missing: run Database\Seeders\LocationSeeder first.');
        }
    }

    /** No order events reach listeners and no request leaves the machine. */
    public static function isolate(): void
    {
        Event::fake([OrderPlaced::class]);
        Http::preventStrayRequests();
    }

    /**
     * Run one combination and roll everything back.
     *
     * @param  array<string, string>  $c
     *
     * @throws RuleViolation
     */
    public function check(array $c): void
    {
        app()->forgetScopedInstances();
        settings()->flush();
        DB::beginTransaction();
        try {
            $this->run($c);
        } finally {
            DB::rollBack();
            settings()->flush();
            app()->forgetScopedInstances();
        }
    }

    /** @param array<string, string> $c */
    private function run(array $c): void
    {
        $quantity = (int) $c['quantity'];
        $phone = '0171'.str_pad((string) $this->random->getInt(0, 9_999_999), 7, '0', STR_PAD_LEFT);

        // ---- Shop setting: free delivery over a limit -------------------------------
        $shopFree = match ($c['shop_free']) {
            'below' => 100,               // ৳1: almost every order is above it
            'above' => 100_000_000_000,   // far above any order here
            default => 0,
        };
        settings()->set('checkout.free_delivery_over', $shopFree);

        // ---- Catalog -----------------------------------------------------------------
        $deliveryAttrs = match ($c['delivery_rule']) {
            'free' => ['delivery_charge_mode' => Product::DELIVERY_FREE],
            'fixed' => ['delivery_charge_mode' => Product::DELIVERY_FIXED, 'delivery_charge' => self::FIXED_DELIVERY],
            default => [],
        };
        $variant = null;
        $components = [];   // [Product, quantity per bundle]
        switch ($c['product']) {
            case 'variable':
                $primary = $this->product('Matrix Shirt', 40000, 100, ['type' => 'variable'] + $deliveryAttrs);
                $variant = ProductVariant::query()->create(['product_id' => $primary->id, 'title' => 'Large', 'price' => self::VARIANT_PRICE, 'is_active' => true]);
                $variant->forceFill(['stock' => 100])->save();
                $catalogUnit = self::VARIANT_PRICE;
                break;
            case 'bundle':
                $partA = $this->product('Matrix Part A', 50000, 200);
                $partB = $this->product('Matrix Part B', 60000, 200);
                $primary = $this->product('Matrix Bundle', self::BUNDLE_PRICE, 0, ['type' => 'bundle'] + $deliveryAttrs);
                $primary->bundleItems()->create(['component_product_id' => $partA->id, 'quantity' => 1]);
                $primary->bundleItems()->create(['component_product_id' => $partB->id, 'quantity' => 2]);
                $components = [[$partA, 1], [$partB, 2]];
                $catalogUnit = self::BUNDLE_PRICE;
                break;
            case 'out_of_stock':
                $primary = $this->product('Matrix Empty', self::SIMPLE_PRICE, 0, $deliveryAttrs);
                $catalogUnit = self::SIMPLE_PRICE;
                break;
            case 'hidden':
                $primary = $this->product('Matrix Draft', self::SIMPLE_PRICE, 100, ['status' => 'draft'] + $deliveryAttrs);
                $catalogUnit = self::SIMPLE_PRICE;
                break;
            case 'preorder':
                $primary = $this->product('Matrix Preorder', self::SIMPLE_PRICE, 0, ['preorder_mode' => Product::PREORDER_OPEN, 'preorder_advance_percent' => 50] + $deliveryAttrs);
                $catalogUnit = self::SIMPLE_PRICE;
                break;
            default:
                $primary = $this->product('Matrix Oil', self::SIMPLE_PRICE, 100, $deliveryAttrs);
                $catalogUnit = self::SIMPLE_PRICE;
        }
        $second = $c['second_line'] === 'yes' ? $this->product('Matrix Honey', self::SECOND_LINE_PRICE, 100) : null;

        // ---- Offer ---------------------------------------------------------------------
        $landingPage = null;
        $offerPrice = $catalogUnit - self::LANDING_DISCOUNT;
        $landingFree = $c['landing_free_delivery'] === 'yes';
        switch ($c['offer']) {
            case 'combo':
                Promotion::query()->create(['name' => 'Matrix combo', 'type' => 'combo_price', 'is_active' => true, 'rule' => [
                    'items' => [['product_id' => $primary->id, 'variant_id' => $variant?->id, 'quantity' => 2]],
                    'price' => 2 * $catalogUnit - self::COMBO_SAVING,
                ]]);
                break;
            case 'tier':
                Promotion::query()->create(['name' => 'Matrix tier', 'type' => 'quantity_tier', 'is_active' => true, 'rule' => [
                    'product_ids' => [$primary->id], 'tiers' => [['min_qty' => 2, 'percent_bp' => 500], ['min_qty' => 3, 'percent_bp' => 1000]],
                ]]);
                break;
            case 'landing_live':
            case 'landing_ended':
                $ended = $c['offer'] === 'landing_ended';
                $landingPage = LandingPage::query()->create([
                    'title' => 'Matrix page', 'slug' => 'matrix-'.Str::lower(Str::random(8)), 'status' => 'active',
                    'settings' => ['free_delivery' => $landingFree],
                    'starts_at' => now()->subDays(10), 'ends_at' => $ended ? now()->subDay() : now()->addDays(10),
                ]);
                $landingPage->products()->create(['product_id' => $primary->id, 'product_variant_id' => $variant?->id, 'offer_price' => $offerPrice, 'default_quantity' => 1]);
                break;
        }
        $landingLive = $c['offer'] === 'landing_live';

        // ---- Buyer -------------------------------------------------------------------
        if ($c['buyer'] === 'blocked') {
            Customer::query()->create(['phone' => $phone, 'name' => 'Blocked Buyer'])->forceFill(['is_blocked' => true])->save();
        }

        // ---- Coupon ------------------------------------------------------------------
        $coupon = $this->coupon($c['coupon'], $phone);
        $couponValid = in_array($c['coupon'], ['none', 'fixed', 'percent', 'free_delivery'], true);

        // ---- Address -----------------------------------------------------------------
        [$districtId, $thanaId, $expectedThanaId, $expectedZone] = $this->address($c['area']);

        // ---- Request -----------------------------------------------------------------
        $items = [['product_id' => $primary->id, 'variant_id' => $variant?->id, 'quantity' => $quantity, 'landing_page_id' => $landingPage?->id]];
        if ($second) {
            $items[] = ['product_id' => $second->id, 'variant_id' => null, 'quantity' => 1, 'landing_page_id' => null];
        }
        $request = new OrderRequest(
            checkoutToken: (string) Str::uuid(), items: $items, name: 'Matrix Buyer', phone: $phone,
            address: 'House 1, Road 2', districtId: $districtId, thanaId: $thanaId,
            landingPageId: $landingPage?->id, couponCode: $coupon?->code,
        );

        // ---- What must happen --------------------------------------------------------
        $quantityValid = $quantity >= 1 && $quantity <= CartService::MAX_QUANTITY;
        $productValid = ! in_array($c['product'], ['hidden', 'out_of_stock'], true);
        $preorderOk = $c['product'] !== 'preorder' || app(PaymentManager::class)->hasAdvanceMethod();
        $mustFail = ! $quantityValid || ! $productValid || ! $couponValid || $c['buyer'] === 'blocked' || ! $preorderOk;

        // Stock rows to watch: key => [model class, id, expected change].
        $watch = [];
        $add = function (string $class, int $id, int $change) use (&$watch): void {
            $key = $class.':'.$id;
            $watch[$key] = [$class, $id, ($watch[$key][2] ?? 0) + $change];
        };
        if ($c['product'] === 'bundle') {
            $add(Product::class, $primary->id, 0);   // the bundle's own stock is not used
            foreach ($components as [$part, $per]) {
                $add(Product::class, $part->id, -$per * $quantity);
            }
        } else {
            $add(Product::class, $primary->id, -$quantity);
            if ($variant) {
                $add(ProductVariant::class, $variant->id, -$quantity);
            }
        }
        if ($second) {
            $add(Product::class, $second->id, -1);
        }
        $stockBefore = $this->stockOf($watch);
        $ordersBefore = Order::query()->count();
        $redemptionsBefore = CouponRedemption::query()->count();
        $usedBefore = $coupon ? (int) $coupon->fresh()?->used_count : 0;

        // ---- The same lines priced by the engine alone --------------------------------
        $quote = null;
        if ($quantityValid) {
            $lines = collect($items)->map(function (array $item) use ($variant) {
                $product = Product::query()->with(['bundleItems.component', 'bundleItems.componentVariant'])->findOrFail($item['product_id']);

                return CartService::price($product, $item['variant_id'] ? $variant : null, $item['quantity'], null, $item['landing_page_id']);
            });
            $quote = app(PricingEngine::class)->quote($lines, $coupon?->code, $phone, $expectedZone, $landingLive ? $landingPage : null);

            if (! $couponValid) {
                $this->assert($quote->couponError !== null, 'invalid coupon is refused by the engine', $c, 'couponError is null');
                $this->assert(collect($quote->discounts)->where('type', 'coupon')->isEmpty(), 'invalid coupon gives no discount', $c,
                    'quote has a coupon discount of '.collect($quote->discounts)->where('type', 'coupon')->sum('amount'));
            }
        }

        // ---- Place the order ------------------------------------------------------------
        $order = null;
        $error = null;
        try {
            $order = app(PlaceOrder::class)->handle($request);
        } catch (CheckoutException $e) {
            $error = $e;
        } catch (Throwable $e) {
            throw new RuleViolation('only a CheckoutException may stop an order', $c, get_class($e).': '.$e->getMessage());
        }

        if ($mustFail) {
            $this->assert($error !== null, 'invalid input is refused', $c, 'an order was placed (#'.$order?->order_number.')');
            $this->assert(! Order::query()->where('checkout_token', $request->checkoutToken)->exists() && Order::query()->count() === $ordersBefore,
                'a refused order leaves no order row', $c, 'order rows changed');
            $this->assert($this->stockOf($watch) === $stockBefore, 'a refused order leaves stock unchanged', $c,
                json_encode(['before' => $stockBefore, 'after' => $this->stockOf($watch)]) ?: '');
            $this->assert(CouponRedemption::query()->count() === $redemptionsBefore && ($coupon ? (int) $coupon->fresh()?->used_count : 0) === $usedBefore,
                'a refused order does not use the coupon', $c, 'coupon use changed');
            $this->refused++;

            return;
        }

        $this->assert($error === null && $order !== null, 'a valid order is placed', $c, 'refused with: '.$error?->getMessage());
        /** @var Order $order */
        /** @var Quote $quote */
        $order = Order::query()->with('items')->findOrFail($order->id);

        // Money fields: integers, never negative, total adds up.
        foreach (['subtotal', 'discount_amount', 'delivery_charge', 'total'] as $field) {
            $this->assert(is_int($order->{$field}) && $order->{$field} >= 0, 'money is a non-negative integer', $c, $field.' = '.var_export($order->{$field}, true));
        }
        $this->assert($order->total === $order->subtotal - $order->discount_amount + $order->delivery_charge, 'total = subtotal - discount + delivery', $c,
            "{$order->total} vs {$order->subtotal} - {$order->discount_amount} + {$order->delivery_charge}");
        $this->assert($order->discount_amount <= $order->subtotal, 'discount never above subtotal', $c, "{$order->discount_amount} > {$order->subtotal}");

        // Lines: stored prices add up, never above the catalog, landing price only on a live page.
        $sum = 0;
        foreach ($order->items as $item) {
            /** @var OrderItem $item */
            $sum += $item->quantity * $item->unit_price;
            $this->assert($item->line_total === $item->quantity * $item->unit_price, 'line total = quantity x unit price', $c, "item {$item->name}: {$item->line_total}");
            $catalog = $item->product_id === $primary->id ? $catalogUnit : self::SECOND_LINE_PRICE;
            $this->assert($item->unit_price <= $catalog, 'unit price never above the catalog price', $c, "{$item->unit_price} > {$catalog}");
        }
        $this->assert($sum === $order->subtotal, 'sum of item quantity x unit price = subtotal', $c, "{$sum} vs {$order->subtotal}");
        $primaryItem = $order->items->firstWhere('product_id', $primary->id);
        $expectedUnit = $landingLive ? $offerPrice : $catalogUnit;
        $this->assert($primaryItem !== null && $primaryItem->unit_price === $expectedUnit, 'landing offer price applies only on a live page', $c,
            'unit price '.$primaryItem?->unit_price.', expected '.$expectedUnit);
        $expectedSubtotal = $quantity * $expectedUnit + ($second ? self::SECOND_LINE_PRICE : 0);
        $this->assert($order->subtotal === $expectedSubtotal, 'subtotal is priced from the catalog', $c, "{$order->subtotal} vs {$expectedSubtotal}");

        // Same numbers as the pricing engine asked again.
        $this->assert($order->subtotal === $quote->subtotal && $order->discount_amount === $quote->discountTotal && $order->delivery_charge === $quote->deliveryCharge,
            'order equals PricingEngine::quote for the same lines', $c,
            "order {$order->subtotal}/{$order->discount_amount}/{$order->delivery_charge} vs quote {$quote->subtotal}/{$quote->discountTotal}/".var_export($quote->deliveryCharge, true));

        // Offers.
        $offerTotal = (int) collect($quote->discounts)->where('type', 'offer')->sum('amount');
        $expectedOffer = match ($c['offer']) {
            'combo' => self::COMBO_SAVING * intdiv($quantity, 2),
            'tier' => $quantity >= 3 ? intdiv($quantity * $catalogUnit * 1000, 10000) : ($quantity === 2 ? intdiv(2 * $catalogUnit * 500, 10000) : 0),
            default => 0,
        };
        $this->assert($offerTotal === $expectedOffer, 'offer discount as configured', $c, "{$offerTotal} vs {$expectedOffer}");

        // Coupon.
        $couponAmount = (int) collect($quote->discounts)->where('type', 'coupon')->sum('amount');
        $room = max(0, $order->subtotal - $offerTotal);
        $expectedCoupon = match ($c['coupon']) {
            'fixed' => min(10000, $order->subtotal, $room),
            'percent' => min(intdiv($order->subtotal * 2000, 10000), 5000, $room),
            default => 0,
        };
        $this->assert($couponAmount === $expectedCoupon, 'coupon discount as configured', $c, "{$couponAmount} vs {$expectedCoupon}");
        if ($coupon) {
            $redemptions = CouponRedemption::query()->where('order_id', $order->id)->get();
            $this->assert($redemptions->count() === 1 && (int) $redemptions->first()?->coupon_id === $coupon->id
                && (int) $redemptions->first()?->discount_amount === $couponAmount, 'a valid coupon is recorded once', $c, $redemptions->count().' redemptions');
            $this->assert((int) $coupon->fresh()?->used_count === $usedBefore + 1, 'coupon used_count goes up by one', $c, 'used_count '.$coupon->fresh()?->used_count);
            $this->assert($order->coupon_code === $coupon->code, 'order keeps the coupon code', $c, (string) $order->coupon_code);
        } else {
            $this->assert(CouponRedemption::query()->count() === $redemptionsBefore, 'no coupon, no redemption', $c, 'a redemption was written');
        }

        // Address and delivery.
        $this->assert($order->delivery_zone_id === $expectedZone->id, 'the address picks the right delivery zone', $c,
            'zone '.$order->delivery_zone_id.', expected '.$expectedZone->id);
        $this->assert($order->thana_id === $expectedThanaId, 'a thana of another district is not kept', $c, 'thana '.$order->thana_id);
        $expectedDelivery = $this->expectedDelivery($c, $couponValid, $landingLive && $landingFree, $second !== null, $order, $expectedZone, $shopFree);
        $this->assert($order->delivery_charge === $expectedDelivery, 'delivery charge follows the free / fixed / zone rules', $c,
            "{$order->delivery_charge} vs {$expectedDelivery}");

        // Stock.
        $preorderKey = $c['product'] === 'preorder' ? Product::class.':'.$primary->id : null;
        $after = $this->stockOf($watch);
        foreach ($watch as $key => [, , $change]) {
            $this->assert($after[$key] === $stockBefore[$key] + $change, 'stock goes down by the quantity ordered', $c,
                "{$key}: {$stockBefore[$key]} -> {$after[$key]}, expected change {$change}");
            if ($key !== $preorderKey) {
                $this->assert($after[$key] >= 0, 'stock never below zero (except pre-order lines)', $c, "{$key}: {$after[$key]}");
            }
        }

        // The same checkout submitted again.
        $again = app(PlaceOrder::class)->handle($request);
        $this->assert($again->id === $order->id, 'the same checkout token returns the same order', $c, "{$again->id} vs {$order->id}");
        $this->assert($this->stockOf($watch) === $after, 'a repeated checkout changes stock once', $c, 'stock moved again');
        if ($coupon) {
            $this->assert((int) $coupon->fresh()?->used_count === $usedBefore + 1 && CouponRedemption::query()->where('order_id', $order->id)->count() === 1,
                'a repeated checkout uses the coupon once', $c, 'coupon used again');
        }
        $this->placed++;
    }

    /** @param array<string, mixed> $attrs */
    private function product(string $name, int $price, int $stock, array $attrs = []): Product
    {
        $product = Product::query()->create(array_merge([
            'type' => 'simple', 'name' => $name, 'slug' => Str::slug($name).'-'.Str::lower(Str::random(8)), 'price' => $price,
            'status' => 'active', 'published_at' => now()->subDay(),
        ], $attrs));
        $product->forceFill(['stock' => $stock])->save();

        return $product;
    }

    private function coupon(string $kind, string $phone): ?Coupon
    {
        if ($kind === 'none') {
            return null;
        }
        $attrs = match ($kind) {
            'fixed' => ['type' => 'fixed', 'value' => 10000],
            'percent' => ['type' => 'percent', 'value' => 2000, 'max_discount' => 5000],
            'free_delivery' => ['type' => 'free_delivery', 'value' => 0],
            'expired' => ['type' => 'fixed', 'value' => 10000, 'starts_at' => now()->subDays(10), 'ends_at' => now()->subDay()],
            'used_up' => ['type' => 'fixed', 'value' => 10000, 'usage_limit' => 1],
            'wrong_scope' => ['type' => 'percent', 'value' => 1000,
                'product_ids' => [(int) $this->product('Matrix Other', 20000, 10)->id],
                'category_ids' => [(int) Category::query()->create(['name' => 'Matrix Empty Category', 'slug' => 'matrix-cat-'.Str::lower(Str::random(8))])->id]],
            'phone_limit' => ['type' => 'fixed', 'value' => 10000, 'per_phone_limit' => 1],
            'min_spend' => ['type' => 'fixed', 'value' => 10000, 'min_subtotal' => 1_000_000_000],
            default => throw new \InvalidArgumentException("Unknown coupon kind [{$kind}]."),
        };
        $coupon = Coupon::query()->create($attrs + ['code' => 'MX'.Str::upper(Str::random(8)), 'is_active' => true]);

        if ($kind === 'used_up') {
            $coupon->forceFill(['used_count' => 1])->save();
        }
        if ($kind === 'phone_limit') {
            // This phone already used the coupon on an earlier order.
            $customer = Customer::query()->where('phone', $phone)->first() ?? Customer::query()->create(['phone' => $phone]);
            $earlier = (new Order)->forceFill([
                'order_number' => 'HS-MX'.Str::upper(Str::random(6)), 'tracking_key' => Str::random(20), 'checkout_token' => (string) Str::uuid(),
                'customer_id' => $customer->id, 'subtotal' => 50000, 'total' => 50000, 'shipping_name' => 'Earlier Buyer', 'shipping_phone' => $phone,
                'shipping_address' => 'House 1, Road 2', 'placed_at' => now()->subDays(3),
            ]);
            $earlier->save();
            (new CouponRedemption)->forceFill(['coupon_id' => $coupon->id, 'order_id' => $earlier->id, 'phone' => $phone, 'discount_amount' => 10000])->save();
            $coupon->forceFill(['used_count' => 1])->save();
        }

        return $coupon;
    }

    /**
     * District and thana sent, the thana the order must keep, and the zone that must be used.
     *
     * @return array{0: int|null, 1: int|null, 2: int|null, 3: DeliveryZone}
     */
    private function address(string $area): array
    {
        $zoneOf = fn (int $districtId) => DeliveryZone::query()->findOrFail((int) District::query()->whereKey($districtId)->value('delivery_zone_id'));
        $default = fn () => DeliveryZone::query()->where('is_default', true)->first() ?? DeliveryZone::query()->orderByDesc('charge')->firstOrFail();

        return match ($area) {
            // Mirpur has no zone of its own: Dhaka's zone applies.
            'dhaka' => [$this->dhakaId, $this->mirpurId, $this->mirpurId, $zoneOf($this->dhakaId)],
            'outside' => [$this->outsideId, null, null, $zoneOf($this->outsideId)],
            // Savar (a Dhaka thana with its own zone) sent with Rajshahi: the thana is ignored.
            'foreign_thana' => [$this->outsideId, $this->savarId, null, $zoneOf($this->outsideId)],
            default => [null, null, null, $default()],
        };
    }

    /** @param array<string, string> $c */
    private function expectedDelivery(array $c, bool $couponValid, bool $landingFree, bool $hasSecond, Order $order, DeliveryZone $zone, int $shopFree): int
    {
        if (($c['coupon'] === 'free_delivery' && $couponValid) || $landingFree) {
            return 0;
        }

        // Each line's own rule; a line on the shop default needs the area charge.
        $own = [match ($c['delivery_rule']) {
            'free' => 0,
            'fixed' => self::FIXED_DELIVERY,
            default => null,
        }];
        if ($hasSecond) {
            $own[] = null;
        }
        $charges = array_values(array_filter($own, fn ($v) => $v !== null));
        if (in_array(null, $own, true)) {
            // The free-delivery limits compare with what the buyer pays for the goods (after discounts).
            $paid = $order->subtotal - $order->discount_amount;
            $areaFree = ($zone->free_delivery_over !== null && $paid >= $zone->free_delivery_over) || ($shopFree > 0 && $paid >= $shopFree);
            $charges[] = $areaFree ? 0 : (int) $zone->charge;
        }

        return max($charges);
    }

    /**
     * @param  array<string, array{0: class-string, 1: int, 2: int}>  $watch
     * @return array<string, int>
     */
    private function stockOf(array $watch): array
    {
        $stock = [];
        foreach ($watch as $key => [$class, $id]) {
            $stock[$key] = (int) DB::table($class === Product::class ? 'products' : 'product_variants')->where('id', $id)->value('stock');
        }

        return $stock;
    }

    /** @param array<string, string> $c */
    private function assert(bool $holds, string $rule, array $c, string $detail): void
    {
        if (! $holds) {
            throw new RuleViolation($rule, $c, $detail);
        }
    }
}
