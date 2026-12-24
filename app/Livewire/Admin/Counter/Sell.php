<?php

namespace App\Livewire\Admin\Counter;

use App\Domain\Access\Permission as P;
use App\Domain\Branches\Branches;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Counter\CashDrawer;
use App\Domain\Counter\CounterException;
use App\Domain\Counter\CounterReturns;
use App\Domain\Counter\CounterSale;
use App\Domain\Counter\Models\CounterDrawer;
use App\Domain\Counter\SellAtCounter;
use App\Domain\Credit\CustomerCredit;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use App\Domain\Promotions\PricingEngine;
use App\Domain\ShopTypes\Modules;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use App\Domain\Wholesale\Wholesale;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The counter screen (module "counter"): scan or search products, take the money, print a receipt.
 * Everything shown here is for the cashier only; SellAtCounter prices the sale again on the server.
 */
#[Layout('layouts::admin')]
#[Title('Counter')]
class Sell extends Component
{
    /** One per sale: pressing "Complete sale" twice still makes one sale. */
    #[Locked]
    public string $token = '';

    /** @var list<array{product_id: int, variant_id: int|null, quantity: int|string, answers?: array<int|string, mixed>}> */
    public array $items = [];

    public string $phone = '';

    public string $name = '';

    public string $method = 'cash';

    public string $cashGiven = '';

    public string $reference = '';

    public string $staffDiscount = '';

    public ?string $error = null;

    /** Cash in the drawer when it is opened (taka). */
    public string $openingCash = '';

    /** Where the drawer is, for people who work in several branches. */
    public string $branchId = '';

    /** The "Close drawer" box is open. */
    public bool $closing = false;

    public string $countedCash = '';

    public string $closeNote = '';

    /** The "Return" box is open. */
    public bool $returning = false;

    /** Receipt number typed to find the sale. */
    public string $returnNumber = '';

    /** The counter sale found. */
    #[Locked]
    public ?int $returnOrderId = null;

    /** @var array<int|string, int|string> order item id => units coming back */
    public array $returnUnits = [];

    public string $returnMethod = 'cash';

    public string $returnReason = '';

    /** The sale just made, for "Print receipt". */
    #[Locked]
    public ?string $lastOrder = null;

    public function mount(): void
    {
        $this->allow();
        $this->token = (string) Str::uuid();
    }

    /** The permission, and the module switched on: Livewire calls do not pass the route's middleware. */
    private function allow(): void
    {
        $this->authorize(P::SellAtCounter->value);
        abort_unless(Modules::on('counter'), 404);
    }

    #[On('order-product-picked')]
    public function addItem(int $productId, ?int $variantId = null): void
    {
        $this->allow();
        $this->error = null;
        foreach ($this->items as $i => $item) {
            // With add-ons chosen, the next one is a line of its own.
            if ($item['product_id'] === $productId && $item['variant_id'] === $variantId && ! OrderQuestions::answered((array) ($item['answers'] ?? []))) {
                $this->items[$i]['quantity'] = min(Wholesale::most(staff: true), (int) $item['quantity'] + 1);

                return;
            }
        }
        if (count($this->items) < SellAtCounter::MAX_LINES) {
            $product = Product::query()->find($productId);
            $this->items[] = ['product_id' => $productId, 'variant_id' => $variantId, 'quantity' => 1,
                'answers' => $product ? OrderQuestions::blank(app(OrderQuestions::class)->forProduct($product)) : []];
        }
    }

    public function openDrawer(CashDrawer $drawers): void
    {
        $this->allow();
        $this->validate(['openingCash' => ['required', 'regex:/^\d{1,7}(\.\d{1,2})?$/']], ['openingCash.regex' => 'Enter an amount like 2000, or 0.', 'openingCash.required' => 'Enter the cash in the drawer now, or 0.']);
        try {
            $branches = Modules::on('branches') ? Branches::choices(auth()->user()) : collect();
            $branch = $branches->count() === 1 ? $branches->first() : $branches->firstWhere('id', (int) $this->branchId);
            if ($branches->isNotEmpty() && ! $branch) {
                $this->addError('branchId', 'Choose the branch.');

                return;
            }
            $drawers->open(auth()->user(), Money::toPoisha($this->openingCash), $branch);
        } catch (CounterException $e) {
            $this->addError('openingCash', $e->getMessage());

            return;
        }
        $this->reset('openingCash');
        $this->dispatch('hs-toast', message: 'Drawer opened. You can sell now.');
    }

    /** Screen only. */
    public function startClose(): void
    {
        $this->closing = true;
        $this->resetValidation();
    }

    /** Screen only. */
    public function cancelClose(): void
    {
        $this->reset('closing', 'countedCash', 'closeNote');
        $this->resetValidation();
    }

    public function closeDrawer(CashDrawer $drawers): void
    {
        $this->allow();
        $this->validate(['countedCash' => ['required', 'regex:/^\d{1,7}(\.\d{1,2})?$/'], 'closeNote' => ['nullable', 'string', 'max:255']], ['countedCash.regex' => 'Enter an amount like 5000 or 0.', 'countedCash.required' => 'Count the cash in the drawer and enter it.']);
        $drawer = CashDrawer::openFor(auth()->user());
        if (! $drawer) {
            $this->cancelClose();

            return;
        }
        try {
            $closed = $drawers->close($drawer, Money::toPoisha($this->countedCash), $this->closeNote, auth()->user());
        } catch (CounterException $e) {
            $this->addError('closeNote', $e->getMessage());

            return;
        }
        $this->cancelClose();
        $this->clear();
        $diff = (int) $closed->difference();
        session()->flash('status', 'Drawer closed. '.($diff === 0 ? 'The cash is right.' : Money::format(abs($diff)).($diff < 0 ? ' missing.' : ' too much.')));
        $this->redirectRoute('admin.counter', navigate: true);
    }

    /** Screen only. */
    public function startReturn(): void
    {
        $this->cancelReturn();
        $this->returning = true;
    }

    /** Screen only. */
    public function cancelReturn(): void
    {
        $this->reset('returning', 'returnNumber', 'returnOrderId', 'returnUnits', 'returnMethod', 'returnReason');
        $this->resetValidation();
    }

    /** Find a counter sale by its receipt number. */
    public function findSale(): void
    {
        $this->allow();
        $this->resetValidation();
        $this->returnOrderId = null;
        $this->returnUnits = [];
        $number = strtoupper(trim($this->returnNumber));
        $order = $number === '' ? null : Order::query()->seenBy(auth()->user())->where('source', Order::COUNTER)
            ->where(fn ($q) => $q->where('order_number', $number)
                // Typed without the letters in front: any prefix, because the shop can change it (Settings → Orders).
                ->when(preg_match('/^[A-Z0-9]+$/', $number) === 1, fn ($q) => $q->orWhere('order_number', 'like', '%-'.$number)))->with('items')->first();
        if (! $order) {
            $this->addError('returnNumber', 'No counter sale has this receipt number.');

            return;
        }
        $this->returnOrderId = $order->id;
        $this->returnUnits = array_map(fn () => 0, CounterReturns::returnable($order));
        $this->returnMethod = (string) str_replace('counter_', '', $order->payment_method);
        if (! isset(SellAtCounter::METHODS[$this->returnMethod])) {
            $this->returnMethod = 'cash';
        }
    }

    public function makeReturn(CounterReturns $returns): void
    {
        $this->allow();
        $order = $this->returnOrderId ? Order::query()->seenBy(auth()->user())->where('source', Order::COUNTER)->find($this->returnOrderId) : null;
        if (! $order) {
            $this->cancelReturn();

            return;
        }
        $this->validate([
            'returnUnits' => ['array'],
            'returnUnits.*' => ['integer', 'min:0', 'max:'.Wholesale::MAX_QUANTITY],
            'returnMethod' => ['required', 'in:'.implode(',', array_keys(SellAtCounter::METHODS))],
            'returnReason' => ['required', 'string', 'max:255'],
        ], ['returnReason.required' => 'Write why the goods came back.']);
        try {
            $return = $returns->handle($order, $this->returnUnits, $this->returnMethod, $this->returnReason, auth()->user());
        } catch (CounterException $e) {
            $this->addError('returnUnits', $e->getMessage());

            return;
        }
        $this->cancelReturn();
        $this->dispatch('hs-toast', message: 'Return saved. Give back '.Money::format($return->amount).' by '.SellAtCounter::METHODS[$return->method].'.');
    }

    /** Screen only: the + and − buttons. */
    public function changeQuantity(int $index, int $by): void
    {
        if (isset($this->items[$index])) {
            $this->items[$index]['quantity'] = max(1, min(Wholesale::most(staff: true), (int) $this->items[$index]['quantity'] + ($by > 0 ? 1 : -1)));
        }
    }

    /** Screen only. */
    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    /** Screen only: start again with an empty sale. */
    public function clear(): void
    {
        $this->reset('items', 'phone', 'name', 'method', 'cashGiven', 'reference', 'staffDiscount', 'error');
        $this->resetValidation();
    }

    public function sell(SellAtCounter $counter): void
    {
        $this->allow();
        $this->error = null;
        $money = 'regex:/^\d{1,7}(\.\d{1,2})?$/';
        $this->validate([
            'items' => ['required', 'array', 'min:1', 'max:'.SellAtCounter::MAX_LINES],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.Wholesale::most(staff: true)],
            'items.*.answers' => ['nullable', 'array'],
            'phone' => ['nullable', 'string', 'max:20', fn ($a, $v, $fail) => $v === null || trim($v) === '' || Phone::isValid($v) ? null : $fail('Enter a valid mobile number, or leave it empty.')],
            'name' => ['nullable', 'string', 'max:120'],
            'method' => ['required', 'in:'.implode(',', [...array_keys(SellAtCounter::METHODS), Order::ACCOUNT])],
            'cashGiven' => ['nullable', $money],
            'reference' => ['nullable', 'string', 'max:100'],
            'staffDiscount' => ['nullable', $money],
        ], [
            'items.required' => 'Add at least one product.',
            'cashGiven.regex' => 'Enter an amount like 500 or 499.50.',
            'staffDiscount.regex' => 'Enter an amount like 50 or 50.50.',
        ]);
        $discount = $this->staffDiscount !== '' ? Money::toPoisha($this->staffDiscount) : 0;
        if ($discount > 0 && ! auth()->user()->can(P::GiveDiscounts->value)) {
            $this->addError('staffDiscount', 'You may not give discounts.');

            return;
        }

        try {
            $order = $counter->handle(new CounterSale(
                token: $this->token,
                items: array_map(fn ($i) => ['product_id' => (int) $i['product_id'], 'variant_id' => $i['variant_id'] ? (int) $i['variant_id'] : null, 'quantity' => (int) $i['quantity'], 'answers' => (array) ($i['answers'] ?? [])], $this->items),
                method: $this->method,
                phone: trim($this->phone) ?: null,
                name: trim($this->name) ?: null,
                cashGiven: $this->method === 'cash' && $this->cashGiven !== '' ? Money::toPoisha($this->cashGiven) : null,
                reference: $this->method !== 'cash' ? (trim($this->reference) ?: null) : null,
                staffDiscount: $discount,
            ), auth()->user());
        } catch (CounterException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->lastOrder = $order->order_number;
        $this->clear();
        $this->token = (string) Str::uuid();
        $this->dispatch('hs-toast', message: 'Sale '.$order->order_number.' done: '.Money::format($order->total).'.');
        $this->dispatch('counter-sold', receipt: route('admin.counter.receipt', ['order' => $order->order_number, 'print' => 1]));
    }

    public function render(PricingEngine $pricing): View
    {
        $products = Product::query()->with(['bundleItems.component', 'bundleItems.componentVariant', 'primaryImage'])
            ->whereKey(array_column($this->items, 'product_id'))->get()->keyBy('id');
        $variants = ProductVariant::query()->whereKey(array_filter(array_column($this->items, 'variant_id')))->get()->keyBy('id');
        $drawer = CashDrawer::openFor(auth()->user());
        $branch = $drawer?->branch;
        Branches::showStock($branch, $products->concat($products->flatMap(fn (Product $p) => $p->bundleItems->pluck('component')->filter())), $variants->concat($products->flatMap(fn (Product $p) => $p->bundleItems->pluck('componentVariant')->filter())));
        $buyer = Phone::isValid($this->phone) ? Customer::query()->where('phone', Phone::normalize($this->phone))->first() : null;
        $group = Wholesale::of($buyer);
        $accountLeft = CustomerCredit::may($buyer) ? max(0, (int) $buyer?->credit_limit - CustomerCredit::owed($buyer)) : null;
        if ($accountLeft === null && $this->method === Order::ACCOUNT) {
            $this->method = 'cash';
        }
        $lines = collect($this->items)->map(function ($item, $index) use ($products, $variants, $group) {
            $product = $products->get($item['product_id']);
            $variant = $item['variant_id'] ? $variants->get($item['variant_id']) : null;

            return $product ? ['index' => $index, 'line' => CartService::price($product, $variant, max(1, min(Wholesale::most(staff: true), (int) $item['quantity'])), answers: (array) ($item['answers'] ?? []), group: $group)] : null;
        })->filter()->values();

        // Display only: SellAtCounter works all of this out again when the sale is made.
        $quote = $lines->isNotEmpty() ? $pricing->quote($lines->pluck('line'), null, Phone::normalize($this->phone)) : null;
        $subtotal = (int) ($quote->subtotal ?? 0);
        $offers = (int) ($quote->discountTotal ?? 0);
        $staff = preg_match('/^\d{1,7}(\.\d{1,2})?$/', $this->staffDiscount) ? min(Money::toPoisha($this->staffDiscount), $subtotal - $offers) : 0;
        $total = $subtotal - $offers - $staff;
        $given = $this->method === 'cash' && preg_match('/^\d{1,7}(\.\d{1,2})?$/', $this->cashGiven) ? Money::toPoisha($this->cashGiven) : null;

        $returnOrder = $this->returning && $this->returnOrderId ? Order::query()->seenBy(auth()->user())->with('items')->find($this->returnOrderId) : null;
        $returnUnits = collect($this->returnUnits)->map(fn ($n) => max(0, (int) $n))->all();

        return view('livewire.admin.counter.sell', [
            'questions' => app(OrderQuestions::class),
            'drawer' => $drawer,
            'branch' => $branch,
            'branches' => ! $drawer && Modules::on('branches') ? Branches::choices(auth()->user()) : collect(),
            'returnOrder' => $returnOrder,
            'returnable' => $returnOrder ? CounterReturns::returnable($returnOrder) : [],
            'returnAmount' => $returnOrder && array_sum($returnUnits) > 0 ? CounterReturns::refundFor($returnOrder, $returnUnits) : 0,
            'drawerTotals' => $drawer ? app(CashDrawer::class)->totals($drawer) : null,
            'lastDrawer' => CounterDrawer::query()->where('user_id', auth()->id())->whereNotNull('closed_at')->latest('closed_at')->first(),
            'lines' => $lines,
            'subtotal' => $subtotal,
            'offers' => $offers,
            'staff' => $staff,
            'total' => $total,
            'change' => $given !== null ? $given - $total : null,
            'methods' => SellAtCounter::METHODS,
            'group' => $group,
            'accountLeft' => $accountLeft,
            'canDiscount' => auth()->user()->can(P::GiveDiscounts->value),
        ]);
    }
}
