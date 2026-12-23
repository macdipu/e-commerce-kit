<?php

namespace App\Livewire\Admin\StockCounts;

use App\Domain\Access\Permission as P;
use App\Domain\Branches\Branches;
use App\Domain\Catalog\Exceptions\StockCountException;
use App\Domain\Catalog\Models\InventoryMovement;
use App\Domain\Catalog\Models\StockCount;
use App\Domain\Catalog\Models\StockCountItem;
use App\Domain\Catalog\Services\StockCounting;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** One stock count: type or scan what is on the shelf, look at the differences, correct the stock. */
#[Layout('layouts::admin')]
class Show extends Component
{
    use WithPagination;

    public const TABS = ['all' => 'All', 'left' => 'Not counted', 'different' => 'Differences'];

    /** Orders in these states have taken their units off the stock, but the goods are still in the shop. */
    private const NOT_SENT = [
        OrderStatus::Pending, OrderStatus::PaymentPending, OrderStatus::PreOrder, OrderStatus::NoAnswer, OrderStatus::OnHold,
        OrderStatus::Scheduled, OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::ReadyToShip,
    ];

    #[Locked]
    public int $countId;

    #[Url(except: 'all')]
    public string $tab = 'all';

    #[Url(except: '')]
    public string $search = '';

    /** Shown under the scan box. */
    #[Locked]
    public string $scanned = '';

    #[Locked]
    public ?string $scanError = null;

    #[Locked]
    public ?string $error = null;

    public function mount(StockCount $stockCount): void
    {
        $this->allow();
        abort_unless(Branches::allows(auth()->user(), Branches::find($stockCount->branch_id)), 404);
        $this->countId = $stockCount->id;
        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'all';
        }
    }

    private function allow(): void
    {
        $this->authorize(P::ManageInventory->value);
    }

    private function count(): StockCount
    {
        return StockCount::query()->findOrFail($this->countId);
    }

    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, 80);
        $this->resetPage();
    }

    /** Screen only. */
    public function setTab(string $tab): void
    {
        $this->tab = array_key_exists($tab, self::TABS) ? $tab : 'all';
        $this->resetPage();
    }

    /** A number typed on the sheet; empty = not counted. */
    public function record(int $itemId, string $units, StockCounting $counting): void
    {
        $this->allow();
        $units = trim($units);
        if ($units !== '' && ! preg_match('/^\d{1,7}$/', $units)) {
            $this->dispatch('hs-toast', message: 'Enter a whole number, like 12 or 0.', error: true);

            return;
        }
        try {
            $counting->record($this->count(), $itemId, $units === '' ? null : (int) $units, auth()->user());
            $this->error = null;
        } catch (StockCountException $e) {
            $this->dispatch('hs-toast', message: $e->getMessage(), error: true);
        }
    }

    /** One scan = one unit. */
    public function scan(string $code, StockCounting $counting): void
    {
        $this->allow();
        $this->reset('scanned', 'scanError');
        try {
            $item = $counting->scan($this->count(), $code, auth()->user());
            $this->scanned = $item->label().': '.number_format((int) $item->counted).' counted';
        } catch (StockCountException $e) {
            $this->scanError = $e->getMessage();
        }
    }

    public function zeroRest(StockCounting $counting): void
    {
        $this->allow();
        try {
            $lines = $counting->zeroRest($this->count(), auth()->user());
            $this->dispatch('hs-toast', message: number_format($lines).' '.($lines === 1 ? 'product' : 'products').' set to 0.');
        } catch (StockCountException $e) {
            $this->error = $e->getMessage();
        }
        $this->resetPage();
    }

    public function apply(StockCounting $counting): void
    {
        $this->allow();
        $this->error = null;
        try {
            $changed = $counting->apply($this->count(), auth()->user());
        } catch (StockCountException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->setTab('different');
        $this->dispatch('hs-toast', message: $changed ? 'Stock corrected for '.number_format($changed).' '.($changed === 1 ? 'product' : 'products').'.' : 'Everything matched. No stock changed.');
    }

    public function cancel(StockCounting $counting): void
    {
        $this->allow();
        try {
            $counting->cancel($this->count(), auth()->user());
        } catch (StockCountException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->dispatch('hs-toast', message: 'Count cancelled. No stock changed.');
    }

    public function render(): View
    {
        $count = StockCount::query()->with(['user:id,name', 'closer:id,name'])->findOrFail($this->countId);
        $term = trim($this->search);
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
        $items = $count->items()->with('counter:id,name')
            ->when($this->tab === 'left', fn ($q) => $q->whereNull('counted'))
            ->when($this->tab === 'different', fn ($q) => $q->different())
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('variant_title', 'like', $like)->orWhere('sku', 'like', $like)))
            ->orderBy('name')->orderBy('product_id')->orderBy('id')->paginate(50);
        $user = auth()->user();

        return view('livewire.admin.stock-counts.show', [
            'count' => $count,
            'items' => $items,
            'waiting' => $count->isOpen() ? $this->waiting(collect($items->items())) : [],
            'totals' => $count->items()->toBase()->selectRaw('COUNT(*) as `lines`, COUNT(counted) as counted,
                COALESCE(SUM(counted <> expected), 0) as different,
                COALESCE(SUM(counted <> expected AND unit_cost IS NULL), 0) as no_cost,
                COALESCE(SUM(GREATEST(CAST(counted AS SIGNED) - expected, 0)), 0) as more,
                COALESCE(SUM(GREATEST(expected - CAST(counted AS SIGNED), 0)), 0) as fewer,
                COALESCE(SUM((CAST(counted AS SIGNED) - expected) * CAST(unit_cost AS SIGNED)), 0) as value')->first(),
            'canCost' => $user->canAny([P::EditProducts->value, P::ManagePurchases->value]),
        ])->title($count->number);
    }

    /**
     * Units sold in orders that have not left the shop yet.
     *
     * @param  Collection<int, StockCountItem>  $items
     * @return array<string, int> "product-variation" => units
     */
    private function waiting(Collection $items): array
    {
        $order = new Order;

        return InventoryMovement::query()->toBase()
            ->join('orders', 'orders.id', '=', 'inventory_movements.reference_id')
            ->where('inventory_movements.reference_type', $order->getMorphClass())
            ->whereIn('inventory_movements.product_id', $items->pluck('product_id')->filter()->unique())
            ->whereRaw('inventory_movements.branch_id <=> ?', [$this->count()->branch_id])
            ->whereIn('orders.status', array_column(self::NOT_SENT, 'value'))
            ->groupBy('inventory_movements.product_id', 'inventory_movements.product_variant_id')
            ->selectRaw('inventory_movements.product_id, inventory_movements.product_variant_id, -SUM(inventory_movements.`change`) as units')
            ->get()->filter(fn ($r) => $r->units > 0)
            ->mapWithKeys(fn ($r) => [$r->product_id.'-'.(int) $r->product_variant_id => (int) $r->units])->all();
    }
}
