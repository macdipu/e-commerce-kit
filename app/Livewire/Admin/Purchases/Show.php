<?php

namespace App\Livewire\Admin\Purchases;

use App\Domain\Access\Permission as P;
use App\Domain\Branches\Branches;
use App\Domain\Branches\Models\Branch;
use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Purchasing;
use App\Domain\Purchasing\PurchasingException;
use App\Domain\ShopTypes\Modules;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One purchase: receive the goods (all or part), close it, pay for it. */
#[Layout('layouts::admin')]
class Show extends Component
{
    use RecordsSupplierPayments;

    #[Locked]
    public int $purchaseId;

    public bool $receiving = false;

    /** @var array<int|string, string> purchase item id => units that came in now */
    public array $receiveUnits = [];

    public string $receiveNote = '';

    /** @var array<int|string, array{on?: string|null, batch?: string|null}> purchase item id => expiry date and batch number */
    public array $dates = [];

    public string $branchId = '';

    public function mount(Purchase $purchase): void
    {
        $this->allow();
        $this->purchaseId = $purchase->id;
    }

    protected function allow(): void
    {
        $this->authorize(P::ManagePurchases->value);
    }

    protected function paymentSupplier(): Supplier
    {
        return Supplier::query()->findOrFail($this->purchase()->supplier_id);
    }

    private function purchase(): Purchase
    {
        return Purchase::query()->findOrFail($this->purchaseId);
    }

    /** Screen only: everything still to come is filled in. */
    public function startReceive(): void
    {
        $this->cancelReceive();
        $this->receiving = true;
        foreach ($this->purchase()->items as $item) {
            if ($item->remaining() > 0) {
                $this->receiveUnits[$item->id] = (string) $item->remaining();
            }
        }
    }

    /** Screen only. */
    public function cancelReceive(): void
    {
        $this->reset('receiving', 'receiveUnits', 'receiveNote', 'branchId', 'dates');
        $this->resetValidation();
    }

    public function receive(Purchasing $purchasing): void
    {
        $this->allow();
        $this->validate([
            'receiveUnits' => ['array'],
            'receiveUnits.*' => ['nullable', 'integer', 'min:0', 'max:'.Purchasing::MAX_QUANTITY],
            'receiveNote' => ['nullable', 'string', 'max:120'],
            'dates.*.on' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
            'dates.*.batch' => ['nullable', 'string', 'max:60'],
        ], ['receiveUnits.*.*' => 'Enter a whole number.', 'dates.*.on.*' => 'Choose a real date.']);
        $branches = $this->branches();
        $branch = $branches->count() === 1 ? $branches->first() : $branches->firstWhere('id', (int) $this->branchId);
        if ($branches->isNotEmpty() && ! $branch) {
            $this->addError('branchId', 'Choose where the goods are.');

            return;
        }
        try {
            $purchase = $purchasing->receive($this->purchase(), array_map(fn ($n) => (int) $n, $this->receiveUnits), $this->receiveNote, auth()->user(), $branch, Modules::on('expiry') ? $this->dates : []);
        } catch (PurchasingException $e) {
            $this->addError('receiveUnits', $e->getMessage());

            return;
        }
        $this->cancelReceive();
        $this->dispatch('hs-toast', message: $purchase->status === 'received' ? 'Everything came in. Stock and cost prices are updated.' : 'Received. Stock is updated; the rest is still to come.');
    }

    public function close(Purchasing $purchasing): void
    {
        $this->allow();
        try {
            $purchase = $purchasing->close($this->purchase(), auth()->user());
        } catch (PurchasingException $e) {
            $this->dispatch('hs-toast', message: $e->getMessage());

            return;
        }
        $this->dispatch('hs-toast', message: $purchase->number.' is '.strtolower($purchase->statusLabel()).'.');
    }

    /** @return Collection<int, Branch> */
    private function branches(): Collection
    {
        return Modules::on('branches') ? Branches::choices(auth()->user()) : new Collection;
    }

    public function render(): View
    {
        $purchase = Purchase::query()->with(['supplier', 'items', 'user:id,name', 'payments.user:id,name'])->findOrFail($this->purchaseId);
        $supplier = Supplier::query()->withBalance()->findOrFail($purchase->supplier_id);

        return view('livewire.admin.purchases.show', [
            'purchase' => $purchase,
            'branches' => $this->receiving ? $this->branches() : new Collection,
            'supplier' => $supplier,
            'paid' => (int) $purchase->payments->sum('amount'),
        ])->title($purchase->number);
    }
}
