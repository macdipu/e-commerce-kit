<?php

namespace App\Domain\Counter;

use App\Domain\Cart\CartService;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Catalog\Models\BundleItem;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Counter\Models\CounterDrawer;
use App\Domain\Credit\CustomerCredit;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\Orders\OrderNumberGenerator;
use App\Domain\Orders\SalesCounter;
use App\Domain\Orders\StockAllocator;
use App\Domain\Payments\Models\Payment;
use App\Domain\Promotions\PricingEngine;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use App\Domain\Wholesale\Wholesale;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A sale at the shop's counter: paid and handed over at once. It becomes an order (source "counter",
 * status Delivered) with one payment record, and takes the stock out of the same stock as the website,
 * so the last piece cannot be sold twice. The cashier's drawer must be open (CashDrawer); the sale belongs to it. Safe against:
 *  - double submission (the token is the order's checkout_token → the first sale is returned),
 *  - price tampering (prices and offers are worked out from the catalog inside the transaction),
 *  - overselling (stock rows are locked; nothing is sold below zero, not even pre-orders).
 * No SMS, courier booking, order sync or ad event follows a counter sale (Order::isCounterSale()).
 */
class SellAtCounter
{
    /** How the buyer paid: key => label. Stored as the payment's purpose "counter_<key>". */
    public const METHODS = ['cash' => 'Cash', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'card' => 'Card'];

    public const MAX_LINES = 60;

    public function __construct(
        private OrderNumberGenerator $numbers,
        private StockAllocator $stock,
        private SalesCounter $sales,
        private PricingEngine $pricing,
    ) {}

    /** @throws CounterException */
    public function handle(CounterSale $sale, User $cashier): Order
    {
        if ($existing = Order::query()->where('checkout_token', $sale->token)->first()) {
            return $existing;
        }
        if (! Str::isUuid($sale->token)) {
            throw new CounterException('Start a new sale.');
        }
        if ($sale->items === [] || count($sale->items) > self::MAX_LINES) {
            throw new CounterException($sale->items === [] ? 'Add at least one product.' : 'At most '.self::MAX_LINES.' lines in one sale.');
        }
        $account = $sale->method === Order::ACCOUNT;
        if (! isset(self::METHODS[$sale->method]) && ! $account) {
            throw new CounterException('Choose how the buyer paid.');
        }
        $phone = null;
        if (trim((string) $sale->phone) !== '') {
            $phone = Phone::normalize($sale->phone) ?? throw new CounterException('Enter a valid mobile number, or leave it empty.');
        }
        if ($account && $phone === null) {
            throw new CounterException('Enter the mobile number of the customer who buys on account.');
        }

        try {
            return DB::transaction(fn () => $this->create($sale, $phone, $cashier), attempts: 5);
        } catch (UniqueConstraintViolationException $e) {
            return Order::query()->where('checkout_token', $sale->token)->first() ?? throw $e;
        } catch (InsufficientStock $e) {
            $name = $e->product->name.($e->variant ? ' ('.$e->variant->title.')' : '');
            throw new CounterException($e->available > 0 ? 'Only '.$e->available.' of “'.$name.'” left.' : '“'.$name.'” is out of stock.');
        }
    }

    private function create(CounterSale $sale, ?string $phone, User $cashier): Order
    {
        $drawer = CounterDrawer::query()->where('user_id', $cashier->id)->where('is_open', true)->lockForUpdate()->first()
            ?? throw new CounterException('Open your cash drawer first.');

        // Same lock order as PlaceOrder (products by id, then customer), so website orders and the counter queue up.
        $ids = array_map(fn (array $i) => (int) $i['product_id'], $sale->items);
        $components = BundleItem::query()->whereIn('bundle_product_id', $ids)->pluck('component_product_id')->all();
        Product::query()->withTrashed()->whereKey(array_unique([...$ids, ...$components]))->orderBy('id')->lockForUpdate()->pluck('id');

        $lines = [];
        $group = Wholesale::forPhone($phone);
        foreach ($sale->items as $item) {
            $product = Product::query()->with(['bundleItems.component', 'bundleItems.componentVariant'])->find($item['product_id']);
            $variant = $item['variant_id'] ? ProductVariant::query()->where('product_id', $product?->id)->find($item['variant_id']) : null;
            $quantity = (int) $item['quantity'];
            if (! $product || ($item['variant_id'] && ! $variant) || $quantity < 1 || $quantity > Wholesale::most(staff: true)) {
                throw new CounterException('One of the products can no longer be sold. Remove it and add it again.');
            }
            $answers = $item['answers'] ?? [];
            $wrong = OrderQuestions::check(app(OrderQuestions::class)->forProduct($product), $answers, enforce: false)['errors'];
            if ($wrong !== []) {
                throw new CounterException($product->name.': '.reset($wrong));
            }
            $line = CartService::price($product, $variant, $quantity, answers: $answers, group: $group);
            if (! $line->purchasable) {
                throw new CounterException('“'.$product->name.'” can no longer be sold. Remove it from the sale.');
            }
            $lines[] = $line;
        }

        // The shop's own offers apply at the counter too; no coupon, no delivery.
        $quote = $this->pricing->quote(collect($lines), null, $phone);
        $subtotal = $quote->subtotal;
        $staffDiscount = max(0, min($sale->staffDiscount, $subtotal - $quote->discountTotal));
        $discount = $quote->discountTotal + $staffDiscount;
        $total = $subtotal - $discount;
        if ($sale->method === 'cash' && $sale->cashGiven !== null && $sale->cashGiven < $total) {
            throw new CounterException('The cash given is less than the total of '.Money::format($total).'.');
        }

        $customer = $phone !== null ? Customer::lockByPhone($phone) : null;
        $account = $sale->method === Order::ACCOUNT;
        if ($account) {
            try {
                CustomerCredit::check($customer, $total);
            } catch (InvalidArgumentException $e) {
                throw new CounterException($e->getMessage());
            }
        }
        $name = trim((string) $sale->name) !== '' ? mb_substr(trim((string) $sale->name), 0, 120) : ($customer?->name ?: 'Walk-in customer');

        $order = new Order;
        $order->forceFill([
            'order_number' => $this->numbers->generate(),
            'tracking_key' => $this->numbers->trackingKey(),
            'checkout_token' => $sale->token,
            'customer_id' => $customer?->id,
            'status' => OrderStatus::Delivered,
            'payment_status' => $total > 0 && ! $account ? 'paid' : 'unpaid',
            'payment_method' => $account ? Order::ACCOUNT : 'counter_'.$sale->method,
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'staff_discount' => $staffDiscount,
            'staff_discount_by' => $staffDiscount > 0 ? $cashier->id : null,
            'applied_discounts' => $quote->discounts ?: null,
            'delivery_charge' => 0,
            'total' => $total,
            'paid_amount' => $account ? 0 : $total,
            'shipping_name' => $name,
            'shipping_phone' => $phone ?? '',
            'shipping_address' => '',
            'source' => Order::COUNTER,
            'counter_drawer_id' => $drawer->id,
            'branch_id' => $drawer->branch_id,
            'created_by' => $cashier->id,
            'placed_at' => now(),
            'confirmed_at' => now(),
            'delivered_at' => now(),
        ])->save();

        foreach ($lines as $line) {
            (new OrderItem)->forceFill(['order_id' => $order->id] + PlaceOrder::itemAttributes($line))->save();
        }
        $this->stock->deduct($order);
        $this->sales->add($order);

        $method = self::METHODS[$sale->method] ?? '';
        $change = $sale->method === 'cash' && $sale->cashGiven !== null ? $sale->cashGiven - $total : null;
        if ($total > 0 && ! $account) {
            (new Payment)->forceFill([
                'order_id' => $order->id,
                'gateway' => Payment::COUNTER,
                'purpose' => 'counter_'.$sale->method,
                'attempt_id' => 'CT'.$order->id.'-'.Str::upper(Str::random(10)),
                'gateway_trx_id' => $sale->reference !== null && trim($sale->reference) !== '' ? mb_substr(trim($sale->reference), 0, 100) : null,
                'amount' => $total,
                'status' => 'paid',
                'payer_account' => $method,
                'note' => $change !== null ? 'Cash given '.Money::format((int) $sale->cashGiven).', change '.Money::format($change) : null,
                'reviewed_by' => $cashier->id,
                'verified_at' => now(),
            ])->save();
        }

        (new OrderStatusHistory)->forceFill([
            'order_id' => $order->id,
            'from_status' => null,
            'to_status' => OrderStatus::Delivered,
            'user_id' => $cashier->id,
            'note' => 'Sold at the counter by '.$cashier->name.($account ? ' — '.Money::format($total).' on the customer\'s account' : ' — paid '.Money::format($total).' by '.$method)
                .($change !== null ? ' (cash given '.Money::format((int) $sale->cashGiven).', change '.Money::format($change).')' : '')
                .($staffDiscount > 0 ? ' — staff discount '.Money::format($staffDiscount) : ''),
        ])->save();

        if ($customer) {
            $customer->name = $customer->name ?: (trim((string) $sale->name) ?: null);
            $customer->orders_count++;
            $customer->delivered_count++;
            $customer->total_spent += $total;
            $customer->last_order_at = now();
            $customer->save();
        }

        return $order;
    }
}
