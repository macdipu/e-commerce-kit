<?php

namespace App\Livewire\Admin\Suppliers;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierPayment;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** The people the shop buys stock from, with what it owes each. */
#[Layout('layouts::admin')]
#[Title('Suppliers')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: false)]
    public bool $archived = false;

    public bool $editing = false;

    #[Locked]
    public ?int $editId = null;

    public string $name = '';

    public string $phone = '';

    public string $address = '';

    public string $note = '';

    public function mount(): void
    {
        $this->allow();
    }

    protected function allow(): void
    {
        $this->authorize(P::ManagePurchases->value);
    }

    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, 80);
        $this->resetPage();
    }

    public function updatedArchived(): void
    {
        $this->resetPage();
    }

    /** Screen only. */
    public function startEdit(?int $id = null): void
    {
        $this->cancelEdit();
        $supplier = $id ? Supplier::query()->find($id) : null;
        $this->editing = true;
        $this->editId = $supplier?->id;
        $this->name = (string) $supplier?->name;
        $this->phone = (string) $supplier?->phone;
        $this->address = (string) $supplier?->address;
        $this->note = (string) $supplier?->note;
    }

    /** Screen only. */
    public function cancelEdit(): void
    {
        $this->reset('editing', 'editId', 'name', 'phone', 'address', 'note');
        $this->resetValidation();
    }

    public function save(AuditLogger $audit): void
    {
        $this->allow();
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s]{6,20}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['name.required' => 'Enter the supplier\'s name.', 'phone.regex' => 'Enter a phone number with digits only.']);
        $data = array_map(fn ($v) => is_string($v) && trim($v) === '' ? null : (is_string($v) ? trim($v) : $v), $data);
        $supplier = $this->editId ? Supplier::query()->findOrFail($this->editId) : new Supplier;
        $supplier->fill($data)->save();
        $audit->log($this->editId ? 'supplier.updated' : 'supplier.created', $supplier);
        $this->cancelEdit();
        $this->dispatch('hs-toast', message: $supplier->name.' saved.');
    }

    /** Archive a supplier (they stay on old purchases), or bring them back. */
    public function toggleArchive(int $id, AuditLogger $audit): void
    {
        $this->allow();
        $supplier = Supplier::query()->findOrFail($id);
        $supplier->update(['is_active' => ! $supplier->is_active]);
        $audit->log($supplier->is_active ? 'supplier.restored' : 'supplier.archived', $supplier);
        $this->dispatch('hs-toast', message: $supplier->name.($supplier->is_active ? ' is back.' : ' archived.'));
    }

    public function render(): View
    {
        $term = trim($this->search);
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
        $suppliers = Supplier::query()->withBalance()->withCount(['purchases as open_count' => fn ($q) => $q->whereIn('status', ['ordered', 'partly_received'])])
            ->where('is_active', ! $this->archived)
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('phone', 'like', $like)))
            ->orderBy('name')->paginate(25);

        return view('livewire.admin.suppliers.index', [
            'suppliers' => $suppliers,
            'owedTotal' => (int) Purchase::query()->sum('received_value') - (int) SupplierPayment::query()->sum('amount'),
        ]);
    }
}
