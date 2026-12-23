<?php

namespace App\Livewire\Admin\Suppliers;

use App\Domain\Access\Permission as P;
use App\Domain\Purchasing\Models\Supplier;
use App\Livewire\Admin\Purchases\RecordsSupplierPayments;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One supplier: what the shop owes, its purchases and the payments made. */
#[Layout('layouts::admin')]
class Show extends Component
{
    use RecordsSupplierPayments;

    #[Locked]
    public int $supplierId;

    public function mount(Supplier $supplier): void
    {
        $this->allow();
        $this->supplierId = $supplier->id;
    }

    protected function allow(): void
    {
        $this->authorize(P::ManagePurchases->value);
    }

    protected function paymentSupplier(): Supplier
    {
        return Supplier::query()->findOrFail($this->supplierId);
    }

    public function render(): View
    {
        $supplier = Supplier::query()->withBalance()->findOrFail($this->supplierId);

        return view('livewire.admin.suppliers.show', [
            'supplier' => $supplier,
            'purchases' => $supplier->purchases()->latest('ordered_on')->latest('id')->limit(50)->get(),
            'payments' => $supplier->payments()->with(['purchase:id,number', 'user:id,name'])->latest('paid_on')->latest('id')->limit(50)->get(),
        ])->title($supplier->name);
    }
}
