<?php

namespace App\Livewire\Admin\Products;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Branches\Branches;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Catalog\FeaturedProducts;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\InventoryService;
use App\Domain\ShopTypes\Modules;
use App\Domain\Support\Clock;
use App\Domain\Support\Money;
use App\Support\Export\CsvDownload;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Products list: tabs (all / active / low stock / out of stock / drafts, plus archived and
 * trash when they have products), search, category filter, sort, sold count from real
 * orders, the "visible in shop" switch, stock adjustments, bulk status and CSV export.
 */
#[Layout('layouts::admin')]
#[Title('Products')]
class Index extends Component
{
    use WithPagination;

    public const TABS = ['all', 'active', 'featured', 'low', 'out', 'draft', 'archived', 'trashed'];

    public const SORTS = [
        'newest' => 'Newest',
        'oldest' => 'Oldest',
        'name' => 'Name A–Z',
        'price_low' => 'Price: low to high',
        'price_high' => 'Price: high to low',
        'stock_low' => 'Stock: lowest first',
        'best_selling' => 'Best selling',
    ];

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $tab = 'all';

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: 'newest')]
    public string $sort = 'newest';

    /** @var list<int> */
    public array $selected = [];

    // Stock adjustment panel
    #[Locked]
    public ?int $stockProductId = null;

    public ?int $stockVariantId = null;

    public int $stockChange = 0;

    public string $stockReason = 'restock';

    public string $stockNote = '';

    public function mount(): void
    {
        $this->authorize(P::ManageProducts->value);
        // Older links (?status=draft, ?stock=low) still land on the right tab.
        $legacy = request()->query('stock') ?: request()->query('status');
        if (is_string($legacy) && in_array($legacy, self::TABS, true) && $this->tab === 'all') {
            $this->tab = $legacy;
        }
        $this->normalise();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'tab', 'category', 'sort'], true)) {
            $this->normalise();
            $this->selected = [];
            $this->resetPage();
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = $tab;
        $this->updated('tab');
    }

    private function normalise(): void
    {
        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'all';
        }
        if (! array_key_exists($this->sort, self::SORTS)) {
            $this->sort = 'newest';
        }
        if ($this->category !== '' && ! ctype_digit($this->category)) {
            $this->category = '';
        }
    }

    // ---- Visible switch ------------------------------------------------------

    /** Show or hide a product in the shop (active ↔ draft). */
    public function toggleVisible(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::EditProducts->value);
        $product = Product::query()->findOrFail($id);
        $old = $product->status->value;
        $product->status = $product->status === ProductStatus::Active ? ProductStatus::Draft : ProductStatus::Active;
        if ($product->status === ProductStatus::Active && ! $product->published_at) {
            $product->published_at = now();
        }
        $product->save();
        $audit->log('product.visibility_changed', $product, ['status' => $old], ['status' => $product->status->value]);

        $this->dispatch('hs-toast', message: $product->status === ProductStatus::Active
            ? "“{$product->name}” is now visible in the shop."
            : "“{$product->name}” is hidden from the shop.");
    }

    // ---- Featured switch -----------------------------------------------------

    /** Feature a product on the home page (first in "All products"), within FeaturedProducts::limit(). */
    public function toggleFeatured(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::EditProducts->value);
        $product = Product::query()->findOrFail($id);
        if (! $product->is_featured && ! FeaturedProducts::hasRoom($product->id)) {
            $this->dispatch('hs-toast', message: FeaturedProducts::fullMessage(), error: true);

            return;
        }
        $product->is_featured = ! $product->is_featured;
        $product->save();
        $audit->log('product.featured_changed', $product, ['is_featured' => ! $product->is_featured], ['is_featured' => $product->is_featured]);

        $this->dispatch('hs-toast', message: $product->is_featured
            ? "“{$product->name}” is featured: it shows first on the home page."
            : "“{$product->name}” is no longer featured.");
    }

    // ---- Stock ---------------------------------------------------------------

    public function openStock(int $productId): void
    {
        $this->authorize(P::ManageInventory->value);
        abort_unless(Branches::atMain(auth()->user()), 403);
        $this->reset(['stockVariantId', 'stockChange', 'stockNote']);
        $this->resetValidation();
        $this->stockReason = 'restock';
        $this->stockProductId = Product::query()->findOrFail($productId)->id;
    }

    public function saveStock(InventoryService $inventory, AuditLogger $audit): void
    {
        $this->authorize(P::ManageInventory->value);
        abort_unless(Branches::atMain(auth()->user()), 403);
        $product = Product::query()->findOrFail($this->stockProductId);

        $this->validate([
            'stockChange' => ['required', 'integer', 'not_in:0', 'between:-100000,100000'],
            'stockReason' => ['required', Rule::in(['restock', 'manual', 'correction', 'return', 'damaged'])],
            'stockNote' => ['nullable', 'string', 'max:255'],
            'stockVariantId' => [$product->isVariable() ? 'required' : 'nullable', 'nullable', 'integer',
                Rule::exists('product_variants', 'id')->where('product_id', $product->id)],
        ], ['stockChange.not_in' => 'Enter how many units to add (e.g. 10) or remove (e.g. -2).']);

        $variant = $this->stockVariantId ? ProductVariant::query()->find($this->stockVariantId) : null;

        try {
            $movement = $inventory->adjust($product, $variant, $this->stockChange, $this->stockReason, null, $this->stockNote ?: null);
        } catch (InsufficientStock $e) {
            $this->addError('stockChange', "Stock cannot go below zero (currently {$e->available}).");

            return;
        }

        $audit->log('inventory.adjusted', $product, [], ['variant' => $variant?->title, 'change' => $this->stockChange, 'balance' => $movement->balance_after, 'reason' => $this->stockReason]);
        $this->stockProductId = null;
        $this->dispatch('hs-toast', message: 'Stock updated.');
    }

    /** "Sold out today", or back on sale. The stock number stays as it is. */
    public function toggleSoldOut(int $productId, AuditLogger $audit): void
    {
        $this->authorize(P::ManageInventory->value);
        abort_unless(Branches::atMain(auth()->user()), 403);
        abort_unless(Modules::on('restaurant'), 404);
        $product = Product::query()->findOrFail($productId);
        $off = ! $product->isSoldOutToday();
        $product->forceFill(['sold_out_until' => $off ? Clock::endOfShopDay() : null])->save();
        $audit->log($off ? 'product.sold_out_today' : 'product.back_on_sale', $product);
        $this->dispatch('hs-toast', message: $product->name.($off ? ' is sold out until tomorrow morning.' : ' is on sale again.'));
    }

    public function closeStock(): void
    {
        $this->stockProductId = null;
        $this->resetValidation();
    }

    // ---- Bulk, delete, restore -----------------------------------------------

    public function bulkStatus(string $status, AuditLogger $audit): void
    {
        $this->authorize(P::EditProducts->value);
        $target = ProductStatus::tryFrom($status) ?? abort(422);
        $ids = array_map('intval', $this->selected);

        Product::query()->whereIn('id', $ids)->get()->each(function (Product $p) use ($target, $audit) {
            $old = $p->status->value;
            $p->status = $target;
            if ($target === ProductStatus::Active && ! $p->published_at) {
                $p->published_at = now();
            }
            $p->save();
            $audit->log('product.status_changed', $p, ['status' => $old], ['status' => $target->value]);
        });

        $this->selected = [];
        $this->dispatch('hs-toast', message: count($ids).' product(s) updated.');
    }

    public function delete(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::DeleteProducts->value);
        $product = Product::query()->findOrFail($id);
        $audit->log('product.deleted', $product, $product->only(['name', 'sku', 'status']));
        $product->delete(); // soft delete: order history keeps working
        $this->dispatch('hs-toast', message: "“{$product->name}” moved to trash.");
    }

    public function restore(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::DeleteProducts->value);
        $product = Product::onlyTrashed()->findOrFail($id);
        $product->restore();
        $audit->log('product.restored', $product);
    }

    // ---- Export --------------------------------------------------------------

    /** Download the products in the current tab, search and category as a CSV file. */
    public function export(AuditLogger $audit): StreamedResponse
    {
        $this->authorize(P::ExportProducts->value);
        $this->normalise();
        $audit->log('products.exported', null, [], ['tab' => $this->tab, 'category' => $this->category ?: null, 'search' => trim($this->search) ?: null]);

        $query = $this->filtered($this->tab)->withSoldUnits()->with('categories:id,name');

        $cur = Money::currency();

        return CsvDownload::make('products', [
            'Name', 'SKU', 'Type', 'Status', 'Visible in shop', 'Brand', 'Categories', "Price ($cur)", "Compare-at price ($cur)",
            'Stock', 'Low-stock alert at', 'Sold', 'Delivery charge', 'Link', 'Created',
        ], $query, fn (Product $p) => [
            $p->name, $p->sku, $p->type->value, $p->trashed() ? 'trash' : $p->status->value, $p->isVisible() && ! $p->trashed(),
            $p->brand, $p->categories->pluck('name')->implode(', '), CsvDownload::taka($p->price), CsvDownload::taka($p->compare_at_price),
            $p->track_stock ? $p->stock : 'not tracked', $p->low_stock_threshold, (int) $p->sold_units,
            match ($p->delivery_charge_mode) {
                Product::DELIVERY_FREE => 'free',
                Product::DELIVERY_FIXED => CsvDownload::taka((int) $p->delivery_charge),
                default => 'shop default',
            },
            $p->url(), $p->created_at?->format('Y-m-d H:i'),
        ]);
    }

    // ---- Query ---------------------------------------------------------------

    /** @return Builder<Product> */
    private function filtered(string $tab, bool $withSearch = true): Builder
    {
        $term = trim($this->search);

        return Product::query()
            ->when($tab === 'trashed', fn ($q) => $q->onlyTrashed())
            ->when(in_array($tab, ['active', 'draft', 'archived'], true), fn ($q) => $q->where('status', $tab))
            ->when($tab === 'featured', fn ($q) => $q->where('is_featured', true))
            ->when($tab === 'low', fn ($q) => $q->lowStock())
            ->when($tab === 'out', fn ($q) => $q->outOfStock())
            ->when($this->category !== '', fn ($q) => $q->whereHas('categories', fn ($c) => $c->where('categories.id', (int) $this->category)))
            ->when($withSearch && $term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', '%'.$term.'%')
                ->orWhere('sku', 'like', '%'.$term.'%')
                ->orWhere('brand', 'like', '%'.$term.'%')
                ->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', '%'.$term.'%'))));
    }

    /** @return array<string, int> */
    private function tabCounts(): array
    {
        $counts = [];
        foreach (self::TABS as $tab) {
            $counts[$tab] = $this->filtered($tab, false)->count();
        }

        return $counts;
    }

    public function render(): View
    {
        $query = $this->filtered($this->tab)
            ->withSoldUnits()
            ->with(['primaryImage', 'categories:id,name', 'variants:id,product_id,title,stock,low_stock_threshold,is_active', 'bundleItems.component', 'bundleItems.componentVariant']);

        match ($this->sort) {
            'oldest' => $query->oldest('id'),
            'name' => $query->orderBy('name')->orderBy('id'),
            'price_low' => $query->orderBy('price')->orderBy('id'),
            'price_high' => $query->orderByDesc('price')->orderByDesc('id'),
            'stock_low' => $query->orderBy('stock')->orderBy('id'),
            'best_selling' => $query->orderByDesc('sold_units')->orderByDesc('id'),
            default => $query->latest('id'),
        };

        $stockProduct = $this->stockProductId ? Product::query()->with('variants')->find($this->stockProductId) : null;
        $user = auth()->user();

        return view('livewire.admin.products.index', [
            'products' => $query->paginate(10),
            'counts' => $this->tabCounts(),
            'categories' => Category::query()->ordered()->get(['id', 'name', 'parent_id']),
            'stockProduct' => $stockProduct,
            'canEdit' => $user->can(P::EditProducts->value),
            'featuredCount' => FeaturedProducts::count(),
            'featuredLimit' => FeaturedProducts::limit(),
            'canCreate' => $user->can(P::CreateProducts->value),
            'canDelete' => $user->can(P::DeleteProducts->value),
            'canStock' => $user->can(P::ManageInventory->value) && Branches::atMain($user),
            'canExport' => $user->can(P::ExportProducts->value),
        ]);
    }
}
