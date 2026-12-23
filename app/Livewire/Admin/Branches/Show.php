<?php

namespace App\Livewire\Admin\Branches;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Branches\Branches;
use App\Domain\Branches\Models\Branch;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\InventoryService;
use App\Domain\ShopTypes\Modules;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** What one branch has on its shelves, and changing it by hand. */
#[Layout('layouts::admin')]
class Show extends Component
{
    use WithPagination;

    public const REASONS = ['restock' => 'New stock', 'manual' => 'Changed by hand', 'damaged' => 'Damaged'];

    #[Locked]
    public int $branchId;

    #[Url(except: '')]
    public string $search = '';

    /** Also products this branch does not have. */
    #[Url(except: false)]
    public bool $all = false;

    /** The line being changed: "product-variation" (0 = none). */
    public ?string $line = null;

    public string $change = '';

    public string $reason = 'restock';

    public string $note = '';

    public function mount(Branch $branch): void
    {
        $this->branchId = $branch->id;
        $this->allow();
    }

    protected function allow(): Branch
    {
        $this->authorize(P::ManageInventory->value);
        abort_unless(Modules::on('branches'), 404);
        $branch = Branch::query()->findOrFail($this->branchId);
        abort_unless(Branches::allows(auth()->user(), $branch), 404);

        return $branch;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedAll(): void
    {
        $this->resetPage();
    }

    /** Screen only. */
    public function open(?string $line = null): void
    {
        $this->reset('change', 'reason', 'note');
        $this->resetValidation();
        $this->line = $line;
    }

    public function save(InventoryService $inventory, AuditLogger $audit): void
    {
        $branch = $this->allow();
        abort_unless($this->line !== null && preg_match('/^(\d+)-(\d+)$/', $this->line, $m), 422);
        $this->validate([
            'change' => ['required', 'integer', 'not_in:0', 'between:-100000,100000'],
            'reason' => ['required', Rule::in(array_keys(self::REASONS))],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['change.*' => 'Enter how many units to add (e.g. 10) or remove (e.g. -2).']);
        $product = Product::query()->where('track_stock', true)->findOrFail((int) $m[1]);
        $variant = $m[2] !== '0' ? ProductVariant::query()->where('product_id', $product->id)->findOrFail((int) $m[2]) : null;
        abort_if($product->isVariable() && ! $variant, 422);
        try {
            $row = $inventory->adjust($product, $variant, (int) $this->change, $this->reason, null, trim($this->note) ?: null, branch: $branch);
        } catch (InsufficientStock $e) {
            $this->addError('change', 'Stock cannot go below zero (currently '.$e->available.').');

            return;
        }
        $audit->log('inventory.adjusted', $product, [], ['branch' => $branch->name, 'variant' => $variant?->title, 'change' => (int) $this->change, 'balance' => $row->balance_after, 'reason' => $this->reason]);
        $this->open();
        $this->dispatch('hs-toast', message: 'Stock updated.');
    }

    public function render(): View
    {
        $branch = $this->allow();
        $term = '%'.addcslashes(trim($this->search), '%_\\').'%';
        // The main branch's number is on the product or variation itself.
        $stock = $branch->is_main ? 'coalesce(v.stock, p.stock)' : 'coalesce(s.stock, 0)';
        $rows = DB::table('products as p')->leftJoin('product_variants as v', 'v.product_id', '=', 'p.id')
            ->when(! $branch->is_main, fn ($q) => $q->leftJoin('branch_stock as s', fn ($j) => $j->on('s.product_id', '=', 'p.id')->whereRaw('s.product_variant_id <=> v.id')->where('s.branch_id', $branch->id)))
            ->whereNull('p.deleted_at')->where('p.track_stock', true)
            ->where(fn ($q) => $q->where('p.type', '!=', 'variable')->orWhereNotNull('v.id'))
            ->whereNot(fn ($q) => $q->where('p.type', 'bundle')->where('p.bundle_stock_mode', 'components'))
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($q) => $q->where('p.name', 'like', $term)->orWhere('p.sku', 'like', $term)->orWhere('v.sku', 'like', $term)))
            ->when(! $this->all && trim($this->search) === '', fn ($q) => $q->whereRaw($stock.' <> 0'))
            ->orderBy('p.name')->orderBy('p.id')->orderBy('v.position')->orderBy('v.id')
            ->selectRaw('p.id as product_id, coalesce(v.id, 0) as variant_id, p.name, v.title, coalesce(v.sku, p.sku) as sku, '.$stock.' as stock')
            ->paginate(40);

        return view('livewire.admin.branches.show', ['branch' => $branch, 'rows' => $rows])->title($branch->name);
    }
}
