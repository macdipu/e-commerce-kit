<?php

namespace App\Livewire\Admin\StockCounts;

use App\Domain\Access\Permission as P;
use App\Domain\Branches\Branches;
use App\Domain\Branches\Models\Branch;
use App\Domain\Catalog\Exceptions\StockCountException;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\StockCount;
use App\Domain\Catalog\Services\StockCounting;
use App\Domain\ShopTypes\Modules;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/** Counts of the goods on the shelves, newest first, and starting a new one. */
#[Layout('layouts::admin')]
#[Title('Stock counts')]
class Index extends Component
{
    use WithPagination;

    public const SCOPES = ['all' => 'All products', 'category' => 'One category', 'scan' => 'Only what I scan'];

    /** The "New count" box is open. */
    public bool $starting = false;

    public string $scope = 'all';

    public string $categoryId = '';

    public string $note = '';

    public string $branchId = '';

    public function mount(): void
    {
        $this->authorize(P::ManageInventory->value);
    }

    /** Screen only. */
    public function startNew(): void
    {
        $this->cancelNew();
        $this->starting = true;
    }

    /** Screen only. */
    public function cancelNew(): void
    {
        $this->reset('starting', 'scope', 'categoryId', 'note', 'branchId');
        $this->resetValidation();
    }

    public function start(StockCounting $counting): void
    {
        $this->authorize(P::ManageInventory->value);
        $this->validate([
            'scope' => ['required', Rule::in(array_keys(self::SCOPES))],
            'categoryId' => ['nullable', 'required_if:scope,category', 'integer'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['categoryId.*' => 'Choose the category.']);
        $category = $this->scope === 'category' ? Category::query()->find((int) $this->categoryId) : null;
        if ($this->scope === 'category' && ! $category) {
            $this->addError('categoryId', 'Choose the category.');

            return;
        }
        $branches = $this->branches();
        $branch = $branches->count() === 1 ? $branches->first() : $branches->firstWhere('id', (int) $this->branchId);
        if ($branches->isNotEmpty() && ! $branch) {
            $this->addError('branchId', 'Choose the branch.');

            return;
        }
        try {
            $count = $counting->start($this->scope, $category, $this->note, auth()->user(), $branch);
        } catch (StockCountException $e) {
            $this->addError('scope', $e->getMessage());

            return;
        }
        $this->redirectRoute('admin.stock-counts.show', $count, navigate: true);
    }

    /** @return Collection<int, Branch> */
    private function branches(): Collection
    {
        return Modules::on('branches') ? Branches::choices(auth()->user()) : new Collection;
    }

    public function render(): View
    {
        return view('livewire.admin.stock-counts.index', [
            'counts' => StockCount::query()->with(['user:id,name', 'branch:id,name'])
                ->when(Branches::of(auth()->user()), fn ($q, $b) => $q->where('branch_id', $b->key()))
                ->withCount(['items', 'items as counted_count' => fn ($q) => $q->whereNotNull('counted'), 'items as different_count' => fn ($q) => $q->different()])
                ->latest('id')->paginate(25),
            'branches' => $this->starting ? $this->branches() : new Collection,
            'categories' => $this->starting ? Category::query()->ordered()->get(['id', 'name', 'parent_id']) : collect(),
        ]);
    }
}
