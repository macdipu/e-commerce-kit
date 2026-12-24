<?php

namespace App\Domain\Orders;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\GiftWrap;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Customers\Models\Customer;
use App\Domain\Handover\Handover;
use App\Domain\Handover\Models\DiningTable;
use App\Domain\Handover\TimeSlots;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Shipping\DeliveryCalculator;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use App\Domain\Wholesale\Wholesale;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Staff edit an order before it goes to the courier: products and quantities,
 * customer details, delivery charge and discount.
 *  - items already in the order keep the price they were sold at; new items
 *    are priced from the catalog, on the server,
 *  - totals and stock are worked out again here (never from the browser),
 *  - the change is written to the order history and the audit log.
 */
class OrderEditor
{
    public function __construct(
        private StockAllocator $stock,
        private DeliveryCalculator $delivery,
        private AuditLogger $audit,
        private SalesCounter $sales,
    ) {}

    public static function isEditable(Order $order): bool
    {
        if ($order->isCounterSale()) {
            return false; // paid and handed over: a mistake is put right by a return at the counter
        }
        if (app(OrderSync::class)->manages($order)) {
            return false; // edited in EcomDrive (or another order management system)
        }

        return ($order->status->needsConfirmation() || in_array($order->status, [OrderStatus::Confirmed, OrderStatus::Processing], true))
            && ! $order->shipments()->where('is_active', true)->exists();
    }

    /**
     * @param  list<array{item_id: int|null, product_id: int, variant_id: int|null, quantity: int, unit_price?: int|null, answers?: array<int|string, mixed>}>  $items  unit_price null = keep the sold price (new products: today's price)
     * @param  array{name: string, phone: string, address: string, district_id: int|null, thana_id: int|null, note: string|null, handover?: string, slot?: string|null, table_id?: int|null, answers?: array<int|string, mixed>, gift?: bool, gift_message?: string|null}  $customer  without "gift", "handover", "slot" or "table_id" that stays as it is; slot '' = as soon as possible
     *
     * @throws InvalidArgumentException|InsufficientStock
     */
    public function update(Order $order, array $items, array $customer, int $deliveryCharge, int $discount, User $by): Order
    {
        if ($items === []) {
            throw new InvalidArgumentException('An order needs at least one product.');
        }
        $phone = Phone::normalize($customer['phone']) ?? throw new InvalidArgumentException('Enter a valid phone number.');
        if ($deliveryCharge < 0 || $discount < 0) {
            throw new InvalidArgumentException('Charges cannot be negative.');
        }
        if ($discount !== $order->discount_amount && ! $by->can(Permission::GiveDiscounts->value)) {
            throw new InvalidArgumentException('You may not change the discount on orders.');
        }

        return DB::transaction(function () use ($order, $items, $customer, $phone, $deliveryCharge, $discount, $by) {
            /** @var Order $locked */
            $locked = Order::query()->with('items')->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $sync = app(OrderSync::class);
            if ($sync->manages($locked)) {
                throw new InvalidArgumentException($sync->lockedMessage());
            }
            if (! self::isEditable($locked)) {
                throw new InvalidArgumentException('This order can no longer be edited: it is already with the courier or closed.');
            }

            $before = $this->snapshot($locked);
            $holdsStock = ! $locked->stock_restored;

            // 1. Put the old items' stock back, change the items, then take stock again.
            if ($holdsStock) {
                $this->stock->restore($locked, 'correction');
            }
            $this->sales->remove($locked);
            $this->replaceItems($locked, $items, $by);
            $locked->unsetRelation('items');
            $this->sales->add($locked);
            if ($holdsStock) {
                $this->stock->deduct($locked, allowBelowZero: $locked->is_preorder); // InsufficientStock rolls everything back
            }

            // 2. Customer details (a new phone number moves the order to that customer).
            $handover = $customer['handover'] ?? $locked->handover;
            if ($handover !== $locked->handover && ! Handover::allowed($handover)) {
                throw new InvalidArgumentException('“'.Handover::label($handover).'” is switched off (Settings → Shop setup).');
            }
            $delivers = $handover === Handover::DELIVERY;
            $deliveryCharge = $delivers ? $deliveryCharge : 0;
            $table = null;
            if ($handover === Handover::TABLE) {
                $tableId = $customer['table_id'] ?? $locked->dining_table_id;
                $table = DiningTable::query()->find($tableId);
                if (! $table && $handover !== $locked->handover) {
                    throw new InvalidArgumentException('Choose the table.');
                }
            }
            $time = ['time_slot_id' => $locked->time_slot_id, 'wanted_from' => $locked->wanted_from, 'wanted_until' => $locked->wanted_until];
            if (isset($customer['slot']) || $handover === Handover::TABLE) {
                try {
                    $time = ($customer['slot'] ?? '') === '' ? array_fill_keys(array_keys($time), null) : TimeSlots::take((string) $customer['slot'], $handover, $locked);
                } catch (CheckoutException $e) {
                    throw new InvalidArgumentException($e->getMessage());
                }
            }
            $district = $delivers && ($customer['district_id'] || District::inUse()) ? District::query()->findOrFail($customer['district_id']) : null;
            $thana = $district && $customer['thana_id'] ? Thana::query()->where('district_id', $district->id)->find($customer['thana_id']) : null;
            if ($phone !== $locked->shipping_phone) {
                if ($locked->onAccount()) {
                    throw new InvalidArgumentException('This order is on the customer\'s account, so its phone number cannot change.');
                }
                $this->moveToCustomer($locked, $phone);
            }

            // 3. Totals, worked out here.
            $subtotal = (int) $locked->items()->sum('line_total');
            $discount = min($discount, $subtotal);
            // Wrapping keeps the price it was sold at; newly added, it costs today's price.
            $gift = $customer['gift'] ?? $locked->is_gift;
            if ($gift && ! $locked->is_gift && ! GiftWrap::enabled()) {
                throw new InvalidArgumentException('Gift wrap is switched off (Settings → Delivery & checkout).');
            }
            $giftCharge = $gift ? ($locked->is_gift ? $locked->gift_charge : GiftWrap::price()) : 0;
            $total = $subtotal - $discount + $deliveryCharge + $giftCharge;
            // The offer / coupon part stays as it was; anything above it is the staff discount.
            $automatic = max(0, $locked->discount_amount - $locked->staff_discount);
            $staffDiscount = max(0, $discount - $automatic);
            $staffDiscountBy = match (true) {
                $staffDiscount === 0 => null,
                $staffDiscount !== $locked->staff_discount => $by->id,
                default => $locked->staff_discount_by,
            };

            $locked->forceFill($time + [
                'dining_table_id' => $table?->id,
                'table_name' => $handover === Handover::TABLE ? ($table->name ?? $locked->table_name) : null,
                'shipping_name' => trim($customer['name']),
                'shipping_phone' => $phone,
                'handover' => $handover,
                'shipping_address' => $delivers ? trim($customer['address']) : '',
                'district_id' => $district?->id,
                'thana_id' => $thana?->id,
                'district_name' => $district?->name,
                'thana_name' => $thana?->name,
                'delivery_zone_id' => $delivers ? $this->delivery->zoneForChoice($district?->id, $thana?->id)?->id : null,
                'customer_note' => $customer['note'] !== null && trim($customer['note']) !== '' ? trim($customer['note']) : null,
                'answers' => OrderQuestions::correct($locked->answers, $customer['answers'] ?? []),
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'staff_discount' => $staffDiscount,
                'staff_discount_by' => $staffDiscountBy,
                'delivery_charge' => $deliveryCharge,
                'is_gift' => $gift,
                'gift_charge' => $giftCharge,
                'gift_message' => $gift ? (array_key_exists('gift_message', $customer) ? GiftWrap::message($customer['gift_message']) : $locked->gift_message) : null,
                'total' => $total,
                'payment_status' => match (true) {
                    $locked->paid_amount <= 0 => 'unpaid',
                    $locked->paid_amount >= $total => 'paid',
                    default => 'partial',
                },
            ])->save();

            $after = $this->snapshot($locked->load('items'));
            $changes = $this->describe($before, $after);
            if ($changes !== []) {
                $locked->forceFill(['edited_by' => $by->id, 'edited_at' => now()])->save();
                (new OrderStatusHistory)->forceFill([
                    'order_id' => $locked->id,
                    'from_status' => $locked->status,
                    'to_status' => $locked->status,
                    'user_id' => $by->id,
                    'note' => 'Order edited: '.implode('; ', $changes),
                ])->save();
                // The audit log is read by staff who may not see full phone numbers, so it
                // keeps the masked form (the comparison above used the full numbers).
                $masked = fn (array $s): array => [...$s, 'phone' => Phone::mask($s['phone'])];
                $this->audit->log('order.edited', $locked, $masked($before), $masked($after));
            }

            return $locked;
        }, attempts: 3);
    }

    /** @param  list<array{item_id: int|null, product_id: int, variant_id: int|null, quantity: int, unit_price?: int|null, answers?: array<int|string, mixed>}>  $items */
    private function replaceItems(Order $order, array $items, User $by): void
    {
        $existing = $order->items->keyBy('id');
        $keep = [];
        // A price other than the sold (or today's) price is a staff decision: it needs the discount permission.
        $priceFor = function (array $row, int $usual) use ($by): int {
            $price = isset($row['unit_price']) ? (int) $row['unit_price'] : $usual;
            if ($price === $usual) {
                return $usual;
            }
            if ($price < 0 || $price > 999_999_999) {
                throw new InvalidArgumentException('Enter a price between 0 and 9,999,999.');
            }
            if (! $by->can(Permission::GiveDiscounts->value)) {
                throw new InvalidArgumentException('You may not change product prices on orders.');
            }

            return $price;
        };

        $group = Wholesale::of($order->customer);
        foreach ($items as $row) {
            $qty = (int) $row['quantity'];
            if ($qty < 1 || $qty > Wholesale::most(staff: true)) {
                throw new InvalidArgumentException('Quantity must be between 1 and '.Wholesale::most(staff: true).'.');
            }

            /** @var OrderItem|null $item */
            $item = $row['item_id'] ? $existing->get($row['item_id']) : null;
            if ($item) {
                if ($qty < $item->serials()->count()) {
                    throw new InvalidArgumentException('“'.$item->name.'” has more serial numbers than '.$qty.'. Remove one on the order page first.');
                }
                // Same product; the price it was sold at unless staff changed it.
                $price = $priceFor($row, (int) $item->unit_price);
                $item->forceFill(['unit_price' => $price, 'quantity' => $qty, 'line_total' => max(0, $price * $qty - $item->discount_amount),
                    'answers' => OrderQuestions::correct($item->answers, $row['answers'] ?? [])])->save();
                $keep[] = $item->id;

                continue;
            }

            $product = Product::query()->with(['bundleItems.component', 'bundleItems.componentVariant'])->find($row['product_id']);
            $variant = $row['variant_id'] ? ProductVariant::query()->find($row['variant_id']) : null;
            if (! $product) {
                throw new InvalidArgumentException('One of the products no longer exists.');
            }
            $answers = $row['answers'] ?? [];
            $wrong = OrderQuestions::check(app(OrderQuestions::class)->forProduct($product), $answers, enforce: false)['errors'];
            if ($wrong !== []) {
                throw new InvalidArgumentException($product->name.': '.reset($wrong));
            }
            $line = CartService::price($product, $variant, $qty, answers: $answers, group: $group);
            if (! $line->purchasable) {
                throw new InvalidArgumentException('“'.$product->name.'” is not available (hidden, deleted or inactive).');
            }
            $attributes = PlaceOrder::itemAttributes($line);
            // Staff type the price of the product; what the chosen add-ons cost comes on top.
            $price = $priceFor($row, $line->unitPrice - $line->extra) + $line->extra;
            $attributes['unit_price'] = $price;
            $attributes['line_total'] = $price * $qty;
            $new = (new OrderItem)->forceFill(['order_id' => $order->id] + $attributes);
            $new->save();
            $keep[] = $new->id;
        }

        $order->items()->whereNotIn('id', $keep)->delete();
    }

    private function moveToCustomer(Order $order, string $phone): void
    {
        $old = Customer::query()->whereKey($order->customer_id)->lockForUpdate()->first();
        if ($old) {
            $old->orders_count = max(0, $old->orders_count - 1);
            $old->save();
        }
        $new = Customer::lockByPhone($phone);
        $new->name = $new->name ?: $order->shipping_name;
        $new->orders_count++;
        $new->save();
        $order->customer_id = $new->id;
    }

    /** @return array<string, mixed> */
    private function snapshot(Order $order): array
    {
        return [
            'items' => $order->items->map(fn (OrderItem $i) => $i->name.($i->variant_title ? ' ('.$i->variant_title.')' : '').($i->answers ? ' ['.OrderQuestions::text($i->answers).']' : '').' × '.$i->quantity.' @ '.Money::format((int) $i->unit_price))->sort()->values()->all(),
            'name' => $order->shipping_name,
            'phone' => $order->shipping_phone,
            'handover' => $order->handoverText(),
            'time' => $order->wanted_from?->format('j M Y, g:i a') ?? 'as soon as possible',
            'address' => $order->shipping_address,
            'area' => trim($order->district_name.', '.$order->thana_name, ', '),
            'note' => $order->customer_note,
            'answers' => OrderQuestions::text($order->answers),
            'gift' => $order->is_gift ? 'yes: '.$order->gift_message : 'no',
            'delivery_charge' => $order->delivery_charge,
            'gift_charge' => $order->gift_charge,
            'discount' => $order->discount_amount,
            'total' => $order->total,
        ];
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     * @return list<string>
     */
    private function describe(array $a, array $b): array
    {
        $out = [];
        if ($a['items'] !== $b['items']) {
            $out[] = 'products now '.implode(', ', $b['items']);
        }
        foreach (['name' => 'name', 'phone' => 'phone', 'handover' => 'how the customer gets it', 'time' => 'time', 'address' => 'address', 'area' => 'area', 'note' => 'note', 'answers' => 'answers', 'gift' => 'gift wrap'] as $key => $label) {
            if ($a[$key] !== $b[$key]) {
                $out[] = $label.' changed';
            }
        }
        foreach (['delivery_charge' => 'delivery charge', 'gift_charge' => 'gift wrap', 'discount' => 'discount', 'total' => 'total'] as $key => $label) {
            if ($a[$key] !== $b[$key]) {
                $out[] = $label.' '.Money::format($a[$key]).' → '.Money::format($b[$key]);
            }
        }

        return $out;
    }
}
