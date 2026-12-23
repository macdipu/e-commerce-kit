<?php

namespace App\Livewire\Admin\Orders;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Branches\Branches;
use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Checkout\GiftWrap;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Credit\CustomerCredit;
use App\Domain\Customers\Models\Customer;
use App\Domain\Fraud\CourierHistoryService;
use App\Domain\Fraud\CourierSummary;
use App\Domain\Handover\Handover;
use App\Domain\Handover\Models\DiningTable;
use App\Domain\Handover\TimeSlots;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Promotions\PricingEngine;
use App\Domain\Shipping\DeliveryCalculator;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use App\Domain\Wholesale\Wholesale;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Staff create an order taken by phone, WhatsApp or Messenger. */
#[Layout('layouts::admin')]
#[Title('Create order')]
class Create extends Component
{
    #[Locked]
    public string $checkoutToken = '';

    /**
     * The incomplete checkout this order was started from, for staff who may not see
     * full phone numbers: its number stays on the server and is read again on save.
     */
    #[Locked]
    public ?string $prefillCheckout = null;

    /** The incomplete checkout this order was started from ("Confirm order" on the Incomplete tab); it becomes this order on save. */
    #[Locked]
    public ?string $fromCheckout = null;

    /**  list<string> what the checkout was missing when the form opened (shown so staff ask for it) */
    #[Locked]
    public array $checkoutMissing = [];

    /** @var array<int, array{product_id: int, variant_id: int|null, quantity: int, answers?: array<int|string, mixed>}> */
    public array $items = [];

    public string $name = '';

    public string $phone = '';

    /** Delivery, or how else the customer gets it (Handover). */
    public string $handover = Handover::DELIVERY;

    public ?int $tableId = null;

    /** A TimeSlots key; '' = as soon as possible. */
    public string $timeKey = '';

    public string $address = '';

    public ?int $districtId = null;

    public ?int $thanaId = null;

    public string $note = '';

    /** The shop's own checkout questions: question id => answer. */
    public array $orderAnswers = [];

    public string $source = 'phone';

    /** cod, or account for an approved customer (checked again when the order is saved) */
    public string $paymentMethod = 'cod';

    public string $deliveryChargeOverride = '';

    /** A discount the staff member gives by hand, in taka (needs "Give staff discounts"). Shown on the order as a staff discount. */
    public string $staffDiscount = '';

    public bool $gift = false;

    public string $giftMessage = '';

    public string $email = '';

    /** A coupon the customer mentioned; checked and applied by the server's PricingEngine. */
    public string $couponCode = '';

    /** The customer already said yes on the phone: confirm the order straight away. */
    public bool $markConfirmed = false;

    public ?string $error = null;

    /** Why the courier check next to the phone number could not run (shown in the Fraud check box). */
    public ?string $courierError = null;

    /** The last number the couriers were asked about, so the same number is not asked twice. */
    #[Locked]
    public ?string $courierCheckedPhone = null;

    public function mount(): void
    {
        $this->authorize(P::CreateOrders->value);
        abort_unless(Branches::atMain(auth()->user()), 403, 'Orders to send are made at the main branch.');
        $this->checkoutToken = (string) Str::uuid();
        $this->orderAnswers = OrderQuestions::blank(app(OrderQuestions::class)->forOrder());

        // Prefill from an incomplete checkout: /admin/orders/create?checkout={uuid}
        $uuid = request()->query('checkout');
        if (is_string($uuid) && Str::isUuid($uuid) && auth()->user()->can(P::ManageIncompleteCheckouts->value)) {
            $session = CheckoutSession::query()->where('uuid', $uuid)->first();
            if ($session) {
                $this->fromCheckout = $uuid;
                $this->checkoutMissing = $session->missing();
                // "Confirm order" from the Incomplete tab: the customer said yes on the call.
                if (request()->query('confirm') === '1' && auth()->user()->can(P::UpdateOrderStatus->value)) {
                    $this->markConfirmed = true;
                }
                if (auth()->user()->can(P::ViewCustomerPhone->value)) {
                    $this->phone = $session->phone;
                } else {
                    // Do not send the full number to the browser; remember where it is instead.
                    $this->prefillCheckout = $uuid;
                }
                $this->name = (string) $session->name;
                $this->address = (string) $session->address;
                $this->districtId = $session->district_id;
                $this->thanaId = $session->thana_id;
                $this->items = collect((array) $session->items)->map(fn ($i) => ['product_id' => (int) $i['product_id'], 'variant_id' => $i['variant_id'] ?? null, 'quantity' => (int) $i['quantity'],
                    'answers' => ($p = Product::query()->find((int) $i['product_id'])) ? OrderQuestions::blank(app(OrderQuestions::class)->forProduct($p)) : []])->all();
            }
        }
    }

    /**
     * The checkout's number, kept server-side. Used when the phone box is left empty
     * by staff who may not see full numbers. Permissions are checked again each time.
     */
    private function prefilledPhone(): ?string
    {
        $user = auth()->user();
        if ($this->prefillCheckout === null || ! $user || $user->can(P::ViewCustomerPhone->value) || ! $user->can(P::ManageIncompleteCheckouts->value)) {
            return null;
        }

        return CheckoutSession::query()->where('uuid', $this->prefillCheckout)->value('phone');
    }

    /** A full number typed: ask the couriers right away (saved answers are used when there are some). */
    public function updatedPhone(): void
    {
        $phone = Phone::normalize($this->phone);
        if ($phone !== $this->courierCheckedPhone) {
            $this->courierError = null;
        }
        if ($phone && $phone !== $this->courierCheckedPhone && auth()->user()->can(P::CheckCourierRecords->value)) {
            $this->runCourierCheck($phone);
        }
    }

    /** "Check now" in the Fraud check box: also works for the number kept from an incomplete checkout. */
    public function checkCourier(): void
    {
        $this->authorize(P::CheckCourierRecords->value);
        $phone = Phone::normalize(trim($this->phone) !== '' ? $this->phone : $this->prefilledPhone());
        if ($phone) {
            $this->runCourierCheck($phone);
        }
    }

    private function runCourierCheck(string $phone): void
    {
        $this->authorize(P::CheckCourierRecords->value);
        $this->courierError = null;
        $this->courierCheckedPhone = $phone;

        // Same limit as the Courier check page: a guard against a stuck key or script.
        $limiter = 'courier-check:'.auth()->id();
        if (RateLimiter::tooManyAttempts($limiter, 30)) {
            $this->courierError = 'Too many checks. Wait '.RateLimiter::availableIn($limiter).' seconds, then press Check now.';

            return;
        }
        RateLimiter::hit($limiter, 60);

        try {
            $service = app(CourierHistoryService::class);
            $lookup = $service->lookup($phone, $service->providers());
        } catch (\Throwable $e) {
            report($e);
            $this->courierError = 'The couriers could not be checked. Try again.';

            return;
        }
        if ($lookup['records'] === [] && $lookup['unavailable'] !== []) {
            $this->courierError = 'The couriers are not answering right now. Try again later.';
        }
        app(AuditLogger::class)->log('customer.courier_checked', null, [], ['phone' => Phone::mask($phone), 'fresh' => false, 'from' => 'create_order']);
    }

    public function updatedDistrictId(): void
    {
        $this->thanaId = null;
    }

    #[On('order-product-picked')]
    public function addItem(int $productId, ?int $variantId = null): void
    {
        $this->authorize(P::CreateOrders->value);
        $this->resetValidation('items'); // "Add at least one product" is no longer true
        // A product with questions gets its own line each time (two names to print = two lines).
        $product = Product::query()->find($productId);
        $asks = $product && app(OrderQuestions::class)->forProduct($product)->isNotEmpty();
        foreach ($this->items as $i => $item) {
            if (! $asks && $item['product_id'] === $productId && $item['variant_id'] === $variantId) {
                $this->items[$i]['quantity']++;

                return;
            }
        }
        $this->items[] = ['product_id' => $productId, 'variant_id' => $variantId, 'quantity' => 1, 'answers' => $product ? OrderQuestions::blank(app(OrderQuestions::class)->forProduct($product)) : []];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    /** @return Collection<int, CartLine> the chosen items, to see whether anything has to be sent */
    private function pricedForKind(): Collection
    {
        $products = Product::query()->whereKey(array_column($this->items, 'product_id'))->get()->keyBy('id');

        return collect($this->items)->map(fn (array $i) => $products->get($i['product_id']))->filter()->map(fn (Product $p) => CartService::price($p, null, 1))->values();
    }

    public function save(PlaceOrder $placeOrder): void
    {
        $this->authorize(P::CreateOrders->value);
        $this->error = null;

        // An empty phone box means "use the number of the checkout this was started from".
        $this->phone = trim($this->phone);
        $phone = $this->phone !== '' ? $this->phone : (string) $this->prefilledPhone();
        $usePrefilled = $this->phone === '' && Phone::isValid($phone);

        $delivers = $this->handover === Handover::DELIVERY && ! Handover::forLines($this->pricedForKind());
        $this->validate([
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')],
            'items.*.variant_id' => ['nullable', 'integer', Rule::exists('product_variants', 'id')],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.Wholesale::most(staff: true)],
            'name' => ['required', 'string', 'max:120'],
            'phone' => [$usePrefilled ? 'nullable' : 'required', fn ($a, $v, $fail) => Phone::isValid($v) ? null : $fail('Enter a valid Bangladeshi mobile number.')],
            'handover' => ['required', Rule::in([...array_keys(Handover::options())])],
            'tableId' => [$this->handover === Handover::TABLE ? 'required' : 'nullable', 'integer', Rule::exists('dining_tables', 'id')],
            'timeKey' => ['nullable', 'string', 'max:30'],
            'address' => [$delivers ? 'required' : 'nullable', 'string', 'max:500'],
            'districtId' => [$delivers ? 'required' : 'nullable', 'integer', Rule::exists('districts', 'id')],
            'thanaId' => ['nullable', 'integer', Rule::exists('thanas', 'id')->where('district_id', $this->districtId)],
            'note' => ['nullable', 'string', 'max:500'],
            'source' => ['required', Rule::in(['phone', 'admin'])],
            'paymentMethod' => ['required', Rule::in(['cod', Order::ACCOUNT])],
            'deliveryChargeOverride' => ['nullable', 'regex:/^\d{1,6}(\.\d{1,2})?$/'],
            'email' => ['nullable', 'email', 'max:120'],
            'couponCode' => ['nullable', 'string', 'max:40'],
            'staffDiscount' => ['nullable', 'regex:/^\d{1,6}(\.\d{1,2})?$/'],
            'markConfirmed' => ['boolean'],
            'gift' => ['boolean'],
            'giftMessage' => ['nullable', 'string', 'max:'.GiftWrap::MAX_MESSAGE],
        ], ['items.required' => 'Add at least one product.', 'staffDiscount.regex' => 'Enter an amount like 50 or 50.50.']);
        if ($this->staffDiscount !== '' && Money::toPoisha($this->staffDiscount) > 0 && ! auth()->user()->can(P::GiveDiscounts->value)) {
            $this->addError('staffDiscount', 'You may not give discounts on orders.');

            return;
        }

        try {
            $order = $placeOrder->handle(new OrderRequest(
                checkoutToken: $this->checkoutToken,
                items: array_map(fn ($i) => ['product_id' => (int) $i['product_id'], 'variant_id' => $i['variant_id'] ? (int) $i['variant_id'] : null, 'quantity' => (int) $i['quantity'], 'answers' => $i['answers'] ?? []], $this->items),
                answers: $this->orderAnswers,
                name: trim($this->name),
                phone: $phone,
                address: trim($this->address),
                districtId: $this->districtId,
                thanaId: $this->thanaId,
                note: trim($this->note) ?: null,
                source: $this->source,
                paymentMethod: $this->paymentMethod,
                createdBy: auth()->id(),
                deliveryChargeOverride: $this->deliveryChargeOverride !== '' ? Money::toPoisha($this->deliveryChargeOverride) : null,
                email: trim($this->email) ?: null,
                couponCode: strtoupper(trim($this->couponCode)) ?: null,
                staffDiscount: $this->staffDiscount !== '' ? Money::toPoisha($this->staffDiscount) : 0,
                gift: $this->gift,
                giftMessage: $this->giftMessage,
                handover: $this->handover,
                slot: $this->timeKey !== '' ? $this->timeKey : null,
                tableId: $this->tableId,
            ));
        } catch (CheckoutException $e) {
            $this->error = $e->getMessage();

            return;
        }

        // The checkout it was started from becomes this order, even if staff corrected the phone number.
        if ($this->fromCheckout !== null) {
            CheckoutSession::query()->where('uuid', $this->fromCheckout)->whereIn('status', CheckoutSession::UNORDERED_STATUSES)
                ->update(['status' => 'converted', 'order_id' => $order->id, 'recovered_at' => now(), 'updated_at' => now()]);
        }

        $message = 'Order '.$order->order_number.' created.';
        // "Mark as confirmed": only for staff who may change statuses, through the normal workflow.
        if ($this->markConfirmed && auth()->user()->can(P::UpdateOrderStatus->value)) {
            try {
                app(OrderStatusService::class)->transition($order, OrderStatus::Confirmed, auth()->user(), 'Confirmed by phone when the order was taken');
                $message = 'Order '.$order->order_number.' created and confirmed.';
            } catch (InvalidArgumentException|InsufficientStock $e) {
                $message .= ' It could not be confirmed yet: '.$e->getMessage();
            }
        }
        session()->flash('status', $message);
        $this->redirectRoute('admin.orders.show', ['order' => $order->order_number], navigate: true);
    }

    public function render(): View
    {
        // Returning-customer hint: from the typed number, or the checkout's number kept server-side.
        $hidden = $this->prefilledPhone();
        $lookup = Phone::normalize(trim($this->phone) !== '' ? $this->phone : $hidden);
        $existing = $lookup
            ? Customer::query()->where('phone', $lookup)->first()
            : null;
        $group = Wholesale::of($existing);
        $accountLeft = CustomerCredit::may($existing) ? max(0, (int) $existing?->credit_limit - CustomerCredit::owed($existing)) : null;
        if ($accountLeft === null) {
            $this->paymentMethod = 'cod';
        }

        // Price the chosen items from the catalog for display.
        $lines = collect($this->items)->map(function ($item, $index) use ($group) {
            $product = Product::query()->with(['bundleItems.component', 'bundleItems.componentVariant'])->find($item['product_id']);
            $variant = $item['variant_id'] ? ProductVariant::query()->with('image')->find($item['variant_id']) : null;

            return $product ? ['index' => $index, 'line' => CartService::price($product, $variant, max(1, (int) $item['quantity']), answers: $item['answers'] ?? [], group: $group, staff: true)] : null;
        })->filter();

        $subtotal = (int) $lines->sum(fn ($l) => $l['line']->total());
        $calculator = app(DeliveryCalculator::class);
        $zone = $this->districtId ? $calculator->zoneFor($this->districtId, $this->thanaId) : null;
        // Display only: the same PricingEngine runs again when the order is saved.
        $code = strtoupper(trim($this->couponCode));
        $quote = $lines->isNotEmpty() ? app(PricingEngine::class)->quote($lines->pluck('line')->values(), $code !== '' ? $code : null, Phone::normalize($this->phone), $zone, delivers: $this->handover === Handover::DELIVERY) : null;
        $discount = (int) ($quote->discountTotal ?? 0);
        // Display only: PlaceOrder applies the same cap (never more than what is left after offers).
        $staffDiscount = $this->staffDiscount !== '' && preg_match('/^\d{1,6}(\.\d{1,2})?$/', $this->staffDiscount)
            ? min(Money::toPoisha($this->staffDiscount), max(0, $subtotal - $discount)) : 0;
        $fixed = Handover::forLines($lines->pluck('line'));
        $delivery = $fixed || $this->handover !== Handover::DELIVERY ? 0 : ($this->deliveryChargeOverride !== '' && preg_match('/^\d{1,6}(\.\d{1,2})?$/', $this->deliveryChargeOverride)
            ? Money::toPoisha($this->deliveryChargeOverride)
            : (int) ($quote->deliveryCharge ?? $calculator->chargeFor($zone, $lines->map(fn ($l) => $l['line']->product), $subtotal) ?? 0));

        $canCheck = auth()->user()->can(P::CheckCourierRecords->value);

        return view('livewire.admin.orders.create', [
            'group' => $group,
            'fixed' => $fixed,
            'accountLeft' => $accountLeft,
            'handovers' => Handover::options(),
            'tables' => $this->handover === Handover::TABLE ? DiningTable::query()->where('is_active', true)->orderBy('id')->pluck('name', 'id') : [],
            'times' => TimeSlots::choices($this->handover),
            'wanted' => null,
            'questions' => app(OrderQuestions::class),
            'discount' => $discount,
            'giftCharge' => $this->gift && GiftWrap::enabled() ? GiftWrap::price() : 0,
            'staffDiscountAmount' => $staffDiscount,
            'canDiscount' => auth()->user()->can(P::GiveDiscounts->value),
            'couponError' => $code !== '' ? $quote?->couponError : null,
            'canConfirm' => auth()->user()->can(P::UpdateOrderStatus->value),
            'canCheck' => $canCheck,
            'canSeePhone' => auth()->user()->can(P::ViewCustomerPhone->value),
            'lookupPhone' => $lookup,
            // Saved courier answers (the check above saves them; render itself never asks a courier).
            'courierSummary' => $canCheck && $lookup ? (CourierSummary::forPhones([$lookup])[$lookup] ?? null) : null,
            'lines' => $lines,
            'subtotal' => $subtotal,
            'delivery' => $delivery,
            'zone' => $zone,
            'existingCustomer' => $existing,
            'maskedPrefillPhone' => $hidden ? Phone::mask(Phone::normalize($hidden) ?? $hidden) : null,
            'districts' => District::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'thanas' => $this->districtId ? Thana::query()->where('district_id', $this->districtId)->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }
}
