<?php

namespace App\Livewire\Admin\Products;

use App\Domain\Access\Permission as P;
use App\Domain\Branches\Branches;
use App\Domain\Catalog\Models\InventoryMovement;
use App\Domain\Catalog\Models\Product;
use App\Domain\Orders\Models\Order;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Every stock change: what, when, why and by whom. Read only (InventoryService writes it). */
#[Layout('layouts::admin')]
#[Title('Stock history')]
class StockHistory extends Component
{
    use WithPagination;

    /** One product (opened from the products list). */
    #[Url(except: '')]
    public string $product = '';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $reason = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public function mount(): void
    {
        $this->authorize(P::ManageInventory->value);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function clearProduct(): void
    {
        $this->product = '';
        $this->resetPage();
    }

    public function render(): View
    {
        $this->authorize(P::ManageInventory->value);
        $day = fn (string $value): ?string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) ? $value : null;
        $term = trim($this->search);
        [$from, $to] = [$day($this->from), $day($this->to)];

        $rows = InventoryMovement::query()
            ->with(['product' => fn ($q) => $q->withTrashed()->select(['id', 'name', 'slug', 'deleted_at']), 'user:id,name', 'reference', 'branch:id,name'])
            ->when(Branches::of(auth()->user()), fn ($q, $b) => $q->where('branch_id', $b->key()))
            ->when(ctype_digit($this->product), fn ($q) => $q->where('product_id', (int) $this->product))
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('variant_title', 'like', '%'.$term.'%')
                ->orWhereIn('product_id', Product::withTrashed()->where(fn ($p) => $p->where('name', 'like', '%'.$term.'%')->orWhere('sku', 'like', '%'.$term.'%'))->select('id'))))
            ->when(isset(InventoryMovement::REASONS[$this->reason]), fn ($q) => $q->where('reason', $this->reason))
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from.' 00:00:00'))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to.' 23:59:59'))
            ->latest('id')->paginate(30);

        return view('livewire.admin.products.stock-history', [
            'rows' => $rows,
            'chosen' => ctype_digit($this->product) ? Product::withTrashed()->find((int) $this->product, ['id', 'name']) : null,
            'filtered' => $term !== '' || $this->reason !== '' || $from || $to,
            'canOrders' => auth()->user()->can(P::ManageOrders->value),
            'canEdit' => auth()->user()->can(P::ManageProducts->value) && auth()->user()->can(P::EditProducts->value),
            'orderOf' => fn (InventoryMovement $m): ?Order => $m->reference instanceof Order ? $m->reference : null,
        ]);
    }
}
