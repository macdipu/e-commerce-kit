<?php

namespace App\Livewire\Admin\Orders;

use App\Domain\Access\Permission as P;
use App\Domain\Bookings\Bookings;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\GiftWrap;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Fraud\CourierSummary;
use App\Domain\Handover\Handover;
use App\Domain\Handover\Models\DiningTable;
use App\Domain\Handover\TimeSlots;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\OrderEditor;
use App\Domain\Shipping\DeliveryCalculator;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use App\Domain\Wholesale\Wholesale;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** Staff edit an order before it goes to the courier. Everything is re-checked in OrderEditor. */
#[Layout('layouts::admin')]
class Edit extends Component
{
    #[Locked]
    public int $orderId;

    /** @var list<array{item_id: int|null, product_id: int, variant_id: int|null, quantity: int, name: string, unit_price: int, price: string, answers?: array<int|string, mixed>, asked?: list<string>}>  price = the box (taka); unit_price = the sold/today's price */
    public array $items = [];

    public string $name = '';

    public string $phone = '';

    /** Delivery, or how else the customer gets it (Handover). */
    public string $handover = Handover::DELIVERY;

    public ?int $tableId = null;

    /** A TimeSlots key; '' = as soon as possible; 'keep' = the time the order has. */
    public string $timeKey = '';

    public string $address = '';

    public ?int $districtId = null;

    public ?int $thanaId = null;

    public string $note = '';

    /** Answers saved with the order, in the same order as on the order. */
    public array $orderAnswers = [];

    public string $deliveryCharge = '';

    public string $discount = '';

    public bool $gift = false;

    public string $giftMessage = '';

    public ?string $error = null;

    /** Shown inside the order page (no page of its own): saving and cancelling tell the order page. */
    #[Locked]
    public bool $inline = false;

    public function mount(Order $order): void
    {
        $this->authorize(P::EditOrders->value);
        abort_unless(Order::query()->seenBy(auth()->user())->whereKey($order->id)->exists(), 404); // another branch's order
        $this->orderId = $order->id;

        $this->items = $order->items->map(fn (OrderItem $i) => [
            'item_id' => $i->id,
            'product_id' => (int) $i->product_id,
            'variant_id' => $i->product_variant_id,
            'quantity' => $i->quantity,
            'name' => $i->name.($i->variant_title ? ' — '.$i->variant_title : ''),
            'unit_price' => $i->unit_price,
            'price' => Money::toInput($i->unit_price),
            'answers' => array_column($i->answers ?? [], 'answer'), 'asked' => array_map(fn (array $a) => $a['id'] === Bookings::ANSWER ? $a['question'].' (change it under Bookings)' : $a['question'], $i->answers ?? []),
        ])->values()->all();
        $this->orderAnswers = array_column($order->answers ?? [], 'answer');
        $this->name = $order->shipping_name;
        // The full number is only sent to the browser for staff allowed to see it.
        // Everyone else gets an empty box (empty = keep the saved number).
        $this->phone = $this->canSeePhone() ? $order->shipping_phone : '';
        $this->handover = $order->handover;
        $this->tableId = $order->dining_table_id;
        $this->timeKey = $order->wanted_from ? 'keep' : '';
        $this->address = $order->shipping_address;
        $this->districtId = $order->district_id;
        $this->thanaId = $order->thana_id;
        $this->note = (string) $order->customer_note;
        $this->deliveryCharge = Money::toDecimal($order->delivery_charge);
        $this->discount = Money::toDecimal($order->discount_amount);
        $this->gift = $order->is_gift;
        $this->giftMessage = (string) $order->gift_message;
    }

    /** Changing a product's price on an order counts as a staff discount (or surcharge). */
    private function canChangePrice(): bool
    {
        return (bool) auth()->user()?->can(P::GiveDiscounts->value);
    }

    /** The price in the box (poisha), or the usual price while the box is not a valid amount. */
    private function priceOf(array $item): int
    {
        $price = (string) ($item['price'] ?? '');

        return $this->canChangePrice() && preg_match('/^\d{1,7}(\.\d{1,2})?$/', $price) ? Money::toPoisha($price) : (int) $item['unit_price'];
    }

    /** What the add-ons chosen for a new line cost (poisha). Lines already in the order have them in their price. */
    private function extraOf(array $item): int
    {
        if ($item['item_id'] !== null || ! array_filter($item['answers'] ?? []) || ! $product = Product::query()->find($item['product_id'])) {
            return 0;
        }

        return OrderQuestions::extra(app(OrderQuestions::class)->forProduct($product), $item['answers']);
    }

    /** "View full customer phone numbers" permission. */
    private function canSeePhone(): bool
    {
        return (bool) auth()->user()?->can(P::ViewCustomerPhone->value);
    }

    public function updatedDistrictId(): void
    {
        $this->thanaId = null;
    }

    #[On('order-product-picked')]
    public function addItem(int $productId, ?int $variantId = null): void
    {
        $this->authorize(P::EditOrders->value);
        foreach ($this->items as $i => $item) {
            if ($item['item_id'] === null && ! OrderQuestions::answered($item['answers'] ?? []) && $item['product_id'] === $productId && $item['variant_id'] === $variantId) {
                $this->items[$i]['quantity']++;

                return;
            }
        }
        $product = Product::query()->visible()->find($productId);
        if (! $product) {
            return;
        }
        $variant = $variantId ? ProductVariant::query()->where('product_id', $productId)->find($variantId) : null;
        $line = CartService::price($product, $variant, 1, group: Wholesale::of(Order::query()->seenBy(auth()->user())->findOrFail($this->orderId)->customer));
        $this->items[] = [
            'item_id' => null, 'product_id' => $productId, 'variant_id' => $variant?->id, 'quantity' => 1,
            'name' => $product->name.($variant ? ' — '.$variant->title : ''), 'unit_price' => $line->unitPrice,
            'price' => Money::toInput($line->unitPrice), 'answers' => OrderQuestions::blank(app(OrderQuestions::class)->forProduct($product)), 'asked' => [],
        ];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    /** An order keeps how it is handed over, also when the shop no longer offers that. */
    private function savedHandover(): string
    {
        return (string) Order::query()->seenBy(auth()->user())->whereKey($this->orderId)->value('handover');
    }

    /** Use the delivery charge of the chosen area again. */
    public function autoDelivery(DeliveryCalculator $calculator): void
    {
        $zone = $this->districtId ? $calculator->zoneFor($this->districtId, $this->thanaId) : null;
        if ($zone) {
            // Products with their own delivery setting (free / fixed) count here too.
            $products = Product::query()->whereIn('id', array_column($this->items, 'product_id'))->get();
            $this->deliveryCharge = Money::toDecimal((int) $calculator->chargeFor($zone, $products, $this->subtotal()));
        }
    }

    public function save(OrderEditor $editor): void
    {
        $this->authorize(P::EditOrders->value);
        $this->error = null;
        $money = ['required', 'regex:/^\d{1,7}(\.\d{1,2})?$/'];
        // Staff who cannot see the full number may leave the box empty to keep the saved one.
        $this->phone = trim($this->phone);
        $keepSavedPhone = ! $this->canSeePhone() && $this->phone === '';

        $delivers = $this->handover === Handover::DELIVERY;
        $this->validate([
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.item_id' => ['nullable', 'integer'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.Wholesale::most(staff: true)],
            'items.*.price' => $money,
            'name' => ['required', 'string', 'max:120'],
            'phone' => [$keepSavedPhone ? 'nullable' : 'required', fn ($a, $v, $fail) => Phone::isValid($v) ? null : $fail('Enter a valid Bangladeshi mobile number.')],
            'handover' => ['required', Rule::in([$this->savedHandover(), ...array_keys(Handover::options())])],
            'tableId' => [$this->handover === Handover::TABLE && $this->savedHandover() !== Handover::TABLE ? 'required' : 'nullable', 'integer', Rule::exists('dining_tables', 'id')],
            'timeKey' => ['nullable', 'string', 'max:30'],
            'address' => [$delivers ? 'required' : 'nullable', 'string', 'max:500'],
            'districtId' => [$delivers ? 'required' : 'nullable', 'integer', Rule::exists('districts', 'id')],
            'thanaId' => ['nullable', 'integer', Rule::exists('thanas', 'id')->where('district_id', $this->districtId)],
            'note' => ['nullable', 'string', 'max:500'],
            'deliveryCharge' => $money,
            'discount' => $money,
            'gift' => ['boolean'],
            'giftMessage' => ['nullable', 'string', 'max:'.GiftWrap::MAX_MESSAGE],
        ], ['items.required' => 'An order needs at least one product.', 'deliveryCharge.regex' => 'Enter an amount like 60 or 60.50.', 'items.*.price.regex' => 'Enter a price like 850 or 850.50.', 'items.*.price.required' => 'Enter a price for every product.', 'discount.regex' => 'Enter an amount like 50 or 50.50.']);

        $order = Order::query()->seenBy(auth()->user())->findOrFail($this->orderId);
        try {
            $editor->update(
                $order,
                array_map(fn ($i) => [
                    'item_id' => $i['item_id'] !== null ? (int) $i['item_id'] : null,
                    'product_id' => (int) $i['product_id'],
                    'variant_id' => $i['variant_id'] !== null ? (int) $i['variant_id'] : null,
                    'quantity' => (int) $i['quantity'],
                    // Only staff allowed to change prices send one; others keep the sold price.
                    'unit_price' => $this->canChangePrice() ? Money::toPoisha($i['price']) : null,
                    'answers' => (array) ($i['answers'] ?? []),
                ], $this->items),
                ['name' => $this->name, 'phone' => $keepSavedPhone ? $order->shipping_phone : $this->phone, 'handover' => $this->handover, 'table_id' => $this->tableId, 'slot' => $this->timeKey === 'keep' ? null : $this->timeKey, 'address' => $this->address, 'district_id' => $this->districtId, 'thana_id' => $this->thanaId, 'note' => $this->note, 'answers' => $this->orderAnswers, 'gift' => $this->gift, 'gift_message' => $this->giftMessage],
                Money::toPoisha($this->deliveryCharge),
                // Only staff allowed to give discounts can change it; others keep the order's discount.
                auth()->user()->can(P::GiveDiscounts->value) ? Money::toPoisha($this->discount) : $order->discount_amount,
                auth()->user(),
            );
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        } catch (InsufficientStock $e) {
            $this->error = 'Not enough stock: '.$e->getMessage();

            return;
        }

        if ($this->inline) {
            $this->dispatch('order-edit-closed', message: 'Order saved.');

            return;
        }
        session()->flash('status', 'Order saved.');
        $this->redirectRoute('admin.orders.show', ['order' => $order->order_number], navigate: true);
    }

    /** Display only; the real total is worked out again on save. */
    private function subtotal(): int
    {
        return (int) collect($this->items)->sum(fn ($i) => ($this->priceOf($i) + $this->extraOf($i)) * max(1, (int) $i['quantity']));
    }

    public function render(): View
    {
        $order = Order::query()->seenBy(auth()->user())->findOrFail($this->orderId);
        $valid = fn (string $v) => preg_match('/^\d{1,7}(\.\d{1,2})?$/', $v) === 1;
        $subtotal = $this->subtotal();
        $delivery = $this->handover === Handover::DELIVERY && $valid($this->deliveryCharge) ? Money::toPoisha($this->deliveryCharge) : 0;
        $discount = $valid($this->discount) ? min(Money::toPoisha($this->discount), $subtotal) : 0;

        $giftPrice = $order->is_gift ? $order->gift_charge : GiftWrap::price();

        return view('livewire.admin.orders.edit', [
            'giftPrice' => $giftPrice,
            'giftCharge' => $this->gift ? $giftPrice : 0,
            'order' => $order,
            'tables' => $this->handover === Handover::TABLE ? DiningTable::query()->where('is_active', true)->orWhere('id', $order->dining_table_id)->orderBy('id')->pluck('name', 'id') : [],
            'times' => TimeSlots::choices($this->handover),
            'wanted' => $order->wantedText(),
            'handovers' => Handover::options() + [$order->handover => $order->handoverText()],
            'questions' => app(OrderQuestions::class),
            'editable' => OrderEditor::isEditable($order),
            'canSeePhone' => $this->canSeePhone(),
            'canCheck' => $canCheck = (bool) auth()->user()?->can(P::CheckCourierRecords->value),
            // Saved courier answers only, for the saved number (never asks a courier).
            'courierSummary' => $canCheck ? (CourierSummary::forPhones([(string) $order->shipping_phone])[(string) $order->shipping_phone] ?? null) : null,
            'maskedPhone' => Phone::mask($order->shipping_phone),
            'canDiscount' => (bool) auth()->user()?->can(P::GiveDiscounts->value),
            'canChangePrice' => $this->canChangePrice(),
            'priceOf' => fn (array $item): int => $this->priceOf($item),
            'extraOf' => fn (array $item): int => $this->extraOf($item),
            // Photo and SKU for each line (display only).
            'products' => Product::query()->with('primaryImage')->whereIn('id', array_column($this->items, 'product_id'))->get(['id', 'sku'])->keyBy('id'),
            'variants' => ProductVariant::query()->with('image')->whereIn('id', array_filter(array_column($this->items, 'variant_id')))->get(['id', 'sku', 'image_id'])->keyBy('id'),
            'existingCustomer' => $order->customer_id ? $order->customer()->first(['id', 'orders_count']) : null,
            'subtotal' => $subtotal,
            'delivery' => $delivery,
            'discountAmount' => $discount,
            'districts' => District::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'thanas' => $this->districtId ? Thana::query()->where('district_id', $this->districtId)->orderBy('name')->get(['id', 'name']) : collect(),
        ])->title('Edit order '.$order->order_number);
    }
}
