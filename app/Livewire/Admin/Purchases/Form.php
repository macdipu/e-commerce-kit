<?php

namespace App\Livewire\Admin\Purchases;

use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Product;
use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Purchasing;
use App\Domain\Purchasing\PurchasingException;
use App\Domain\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/** New purchase, or change one while nothing has come in yet. */
#[Layout('layouts::admin')]
class Form extends Component
{
    #[Locked]
    public ?int $purchaseId = null;

    #[Url(as: 'supplier', except: '')]
    public string $supplierId = '';

    public string $orderedOn = '';

    public string $expectedOn = '';

    public string $note = '';

    /** @var list<array{product_id: int, variant_id: int|null, quantity: string, unit_cost: string}> */
    public array $lines = [];

    public ?string $error = null;

    public function mount(?Purchase $purchase = null): void
    {
        $this->allow();
        $this->orderedOn = now()->toDateString();
        if ($purchase?->exists) {
            if (! $purchase->isEditable()) {
                session()->flash('status', 'Goods have come in for '.$purchase->number.', so its items cannot change.');
                $this->redirectRoute('admin.purchases.show', $purchase, navigate: true);

                return;
            }
            $this->purchaseId = $purchase->id;
            $this->supplierId = (string) $purchase->supplier_id;
            $this->orderedOn = $purchase->ordered_on->toDateString();
            $this->expectedOn = (string) $purchase->expected_on?->toDateString();
            $this->note = (string) $purchase->note;
            $this->lines = $purchase->items->map(fn ($i) => [
                'product_id' => (int) $i->product_id, 'variant_id' => $i->product_variant_id,
                'quantity' => (string) $i->quantity, 'unit_cost' => Money::toInput($i->unit_cost),
            ])->filter(fn ($l) => $l['product_id'] > 0)->values()->all();
        }
    }

    protected function allow(): void
    {
        $this->authorize(P::ManagePurchases->value);
    }

    #[On('order-product-picked')]
    public function addItem(int $productId, ?int $variantId = null): void
    {
        $this->allow();
        $this->error = null;
        foreach ($this->lines as $i => $line) {
            if ($line['product_id'] === $productId && $line['variant_id'] === $variantId) {
                $this->lines[$i]['quantity'] = (string) min(Purchasing::MAX_QUANTITY, (int) $line['quantity'] + 1);

                return;
            }
        }
        if (count($this->lines) >= Purchasing::MAX_LINES) {
            $this->error = 'A purchase can have up to '.Purchasing::MAX_LINES.' items.';

            return;
        }
        $product = Product::query()->with('variants:id,product_id,cost_price')->find($productId, ['id', 'cost_price']);
        $cost = $variantId ? $product?->variants->firstWhere('id', $variantId)?->cost_price : $product?->cost_price;
        $this->lines[] = ['product_id' => $productId, 'variant_id' => $variantId, 'quantity' => '1', 'unit_cost' => Money::toInput($cost)];
    }

    /** Screen only. */
    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    public function save(Purchasing $purchasing): void
    {
        $this->allow();
        $this->error = null;
        $this->validate([
            'supplierId' => ['required', 'integer'],
            'orderedOn' => ['required', 'date_format:Y-m-d'],
            'expectedOn' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:orderedOn'],
            'note' => ['nullable', 'string', 'max:255'],
            'lines' => ['array', 'max:'.Purchasing::MAX_LINES],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:'.Purchasing::MAX_QUANTITY],
            'lines.*.unit_cost' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
        ], [
            'supplierId.required' => 'Choose the supplier.',
            'lines.*.quantity.*' => 'Enter a quantity from 1 to '.number_format(Purchasing::MAX_QUANTITY).'.',
            'lines.*.unit_cost.*' => 'Enter what one unit costs, like 450 or 0.',
            'expectedOn.after_or_equal' => 'The expected date cannot be before the order date.',
        ]);
        $supplier = Supplier::query()->find((int) $this->supplierId);
        if (! $supplier) {
            $this->addError('supplierId', 'Choose the supplier.');

            return;
        }
        $purchase = $this->purchaseId ? Purchase::query()->find($this->purchaseId) : null;
        try {
            $purchase = $purchasing->save($purchase, $supplier, array_map(fn (array $l) => [
                'product_id' => (int) $l['product_id'], 'variant_id' => $l['variant_id'] ? (int) $l['variant_id'] : null,
                'quantity' => (int) $l['quantity'], 'unit_cost' => Money::toPoisha($l['unit_cost']),
            ], $this->lines), CarbonImmutable::parse($this->orderedOn), $this->expectedOn !== '' ? CarbonImmutable::parse($this->expectedOn) : null, $this->note, auth()->user());
        } catch (PurchasingException $e) {
            $this->error = $e->getMessage();

            return;
        }
        session()->flash('status', $purchase->number.' saved. Receive the goods here when they come in.');
        $this->redirectRoute('admin.purchases.show', $purchase, navigate: true);
    }

    public function render(): View
    {
        $products = Product::query()->withTrashed()->whereKey(array_column($this->lines, 'product_id'))
            ->with('variants:id,product_id,title,sku,stock')->get(['id', 'name', 'sku', 'stock', 'track_stock', 'deleted_at'])->keyBy('id');
        $rows = [];
        $total = 0;
        foreach ($this->lines as $i => $line) {
            $product = $products->get($line['product_id']);
            $variant = $line['variant_id'] ? $product?->variants->firstWhere('id', $line['variant_id']) : null;
            $cost = preg_match('/^\d{1,8}(\.\d{1,2})?$/', (string) $line['unit_cost']) ? Money::toPoisha((string) $line['unit_cost']) : 0;
            $qty = max(0, (int) $line['quantity']);
            $total += $cost * $qty;
            $rows[$i] = [
                'name' => ($product->name ?? 'Removed product').($variant ? ' — '.$variant->title : ''),
                'sku' => $variant?->sku ?: $product?->sku,
                'stock' => $variant ? $variant->stock : $product?->stock,
                'line' => $cost * $qty,
            ];
        }

        return view('livewire.admin.purchases.form', [
            'suppliers' => Supplier::query()->where(fn ($q) => $q->where('is_active', true)->orWhere('id', (int) $this->supplierId))->orderBy('name')->get(['id', 'name']),
            'rows' => $rows,
            'total' => $total,
        ])->title($this->purchaseId ? 'Edit purchase' : 'New purchase');
    }
}
