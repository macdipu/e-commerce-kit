<?php

namespace App\Livewire\Admin\Expiry;

use App\Domain\Access\Permission as P;
use App\Domain\Branches\Branches;
use App\Domain\Branches\Models\Branch;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Expiry\ExpiryDates;
use App\Domain\Expiry\Models\StockBatch;
use App\Domain\ShopTypes\Modules;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** What expires when, and goods to take off the shelf. */
#[Layout('layouts::admin')]
#[Title('Expiry dates')]
class Index extends Component
{
    use WithPagination;

    public const SHOW = ['expired' => 'Expired', '30' => 'Next 30 days', '90' => 'Next 90 days', 'all' => 'All'];

    #[Url(except: '30')]
    public string $show = '30';

    #[Url(except: '')]
    public string $branchId = '';

    #[Locked]
    public ?int $productId = null;

    #[Locked]
    public ?int $variantId = null;

    public string $units = '';

    public string $expiresOn = '';

    public string $batchNumber = '';

    /** The batch being thrown away. */
    #[Locked]
    public ?int $throwing = null;

    public string $throwUnits = '';

    public function mount(): void
    {
        $this->allow();
    }

    protected function allow(): void
    {
        $this->authorize(P::ManageInventory->value);
        abort_unless(Modules::on('expiry'), 404);
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['show', 'branchId'], true)) {
            $this->resetPage();
        }
    }

    /** @return Collection<int, Branch> */
    private function branches(): Collection
    {
        return Modules::on('branches') ? Branches::choices(auth()->user()) : new Collection;
    }

    private function branch(): ?Branch
    {
        return Branches::of(auth()->user()) ?? $this->branches()->firstWhere('id', (int) $this->branchId);
    }

    #[On('order-product-picked')]
    public function choose(int $productId, ?int $variantId = null): void
    {
        $this->allow();
        $this->cancel();
        $this->productId = Product::query()->findOrFail($productId)->id;
        $this->variantId = $variantId ? ProductVariant::query()->where('product_id', $productId)->findOrFail($variantId)->id : null;
    }

    /** Screen only. */
    public function cancel(): void
    {
        $this->reset('productId', 'variantId', 'units', 'expiresOn', 'batchNumber', 'throwing', 'throwUnits');
        $this->resetValidation();
    }

    public function save(ExpiryDates $dates): void
    {
        $this->allow();
        $this->validate([
            'units' => ['required', 'integer', 'min:1', 'max:1000000'],
            'expiresOn' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
            'batchNumber' => ['nullable', 'string', 'max:60'],
        ], ['units.*' => 'Enter how many units have this date.', 'expiresOn.*' => 'Choose the expiry date.']);
        $product = Product::query()->findOrFail((int) $this->productId);
        $variant = $this->variantId ? ProductVariant::query()->where('product_id', $product->id)->findOrFail($this->variantId) : null;
        try {
            $dates->add($product, $variant, (int) $this->units, Carbon::parse($this->expiresOn), $this->batchNumber, auth()->user(), $this->branch());
        } catch (InvalidArgumentException $e) {
            $this->addError('units', $e->getMessage());

            return;
        }
        $this->cancel();
        $this->dispatch('hs-toast', message: 'Expiry date saved.');
    }

    /** Screen only. */
    public function startThrow(int $id): void
    {
        $this->cancel();
        $batch = ExpiryDates::list($this->branch())->firstWhere('id', $id);
        $this->throwing = $batch?->id;
        $this->throwUnits = (string) $batch?->units;
    }

    public function throwAway(ExpiryDates $dates): void
    {
        $this->allow();
        $this->validate(['throwUnits' => ['required', 'integer', 'min:1', 'max:1000000']], ['throwUnits.*' => 'Enter how many you throw away.']);
        try {
            $dates->throwAway(StockBatch::query()->findOrFail((int) $this->throwing), (int) $this->throwUnits, auth()->user());
        } catch (InvalidArgumentException $e) {
            $this->addError('throwUnits', $e->getMessage());

            return;
        }
        $this->cancel();
        $this->dispatch('hs-toast', message: 'Taken out of stock.');
    }

    public function forget(int $id, ExpiryDates $dates): void
    {
        $this->allow();
        try {
            $dates->forget(StockBatch::query()->findOrFail($id), auth()->user());
        } catch (InvalidArgumentException $e) {
            $this->dispatch('hs-toast', message: $e->getMessage(), error: true);
        }
    }

    public function render(): View
    {
        $all = ExpiryDates::list($this->branch(), match ($this->show) {
            'expired' => -1, '90' => 90, 'all' => null, default => ExpiryDates::SOON,
        });
        $page = $this->getPage();

        return view('livewire.admin.expiry.index', [
            'batches' => new LengthAwarePaginator($all->forPage($page, 40)->values(), $all->count(), 40, $page),
            'branches' => $this->branches(),
            'product' => $this->productId ? Product::query()->find($this->productId) : null,
            'variant' => $this->variantId ? ProductVariant::query()->find($this->variantId) : null,
            'thrown' => $this->throwing ? StockBatch::query()->with(['product', 'variant'])->find($this->throwing) : null,
        ]);
    }
}
