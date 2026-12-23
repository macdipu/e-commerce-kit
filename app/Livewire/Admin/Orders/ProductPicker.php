<?php

namespace App\Livewire\Admin\Orders;

use App\Domain\Access\Permission as P;
use App\Domain\Branches\Branches;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\ShopTypes\Modules;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The "Search product or SKU" box on Create order, Edit order and the Counter. It is its own small component,
 * so each keystroke only runs this search, not the whole order form (prices, delivery, coupon).
 * Picking a row tells the parent page, which adds the line and checks it again on save.
 * On a purchase (forPurchase) it also finds drafts and hidden products, and leaves out bundles without their own stock.
 */
class ProductPicker extends Component
{
    public string $search = '';

    /** "Browse products": list the shop's products without typing a search. */
    public bool $browse = false;

    /** Used on New purchase. */
    #[Locked]
    public bool $forPurchase = false;

    /** Show this branch's stock (Counter, moving goods); empty = main branch. */
    #[Locked]
    public ?int $branchId = null;

    public function mount(?int $branchId = null): void
    {
        $this->authorizeUse();
        $this->branchId = $branchId;
    }

    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, 80);
    }

    public function pick(int $productId, ?int $variantId = null): void
    {
        $this->authorizeUse();
        $this->search = '';
        $this->browse = false;
        $this->dispatch('order-product-picked', productId: $productId, variantId: $variantId);
    }

    public function close(): void
    {
        $this->browse = false;
    }

    private function authorizeUse(): void
    {
        $user = auth()->user();
        if ($this->forPurchase) {
            abort_unless($user?->canAny([P::ManagePurchases->value, P::ManageInventory->value, P::ManageWholesale->value]), 403);

            return;
        }
        abort_unless($user?->canAny([P::CreateOrders->value, P::EditOrders->value]) || ($user?->can(P::SellAtCounter->value) && Modules::on('counter')), 403);
    }

    /** @return Collection<int, array{product: int, variant: int|null, name: string, sku: string|null, price: int, stock: int|null, thumb: string|null}> */
    private function rows(): Collection
    {
        $term = trim($this->search);
        if ($term === '' && ! $this->browse) {
            return collect();
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

        $products = Product::query()
            ->when(! $this->forPurchase, fn ($q) => $q->visible())
            ->when($this->forPurchase, fn ($q) => $q->whereNot(fn ($q) => $q->where('type', 'bundle')->where('bundle_stock_mode', 'components')))
            ->select(['id', 'type', 'name', 'sku', 'price', 'track_stock', 'stock'])
            ->with([
                'primaryImage:id,product_id,path,sizes,position',
                'variants' => fn ($q) => $q->where('is_active', true)->select(['id', 'product_id', 'title', 'sku', 'price', 'stock', 'image_id', 'position'])->orderBy('position'),
            ])
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', $like)
                ->orWhere('sku', $term)
                ->orWhereHas('variants', fn ($v) => $v->where('is_active', true)->where('sku', $term))))
            // Names that start with the search first, then the rest A–Z.
            ->when($term !== '', fn ($q) => $q->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', [str_replace('%', '', $like).'%']))
            ->orderBy('name')
            ->limit($term === '' ? 20 : 10)
            ->get();

        if ($this->branchId) {
            Branches::showStock(Branches::find($this->branchId), $products, $products->flatMap(fn (Product $p) => $p->variants));
        }

        // Variant photos, when a variant has its own.
        $variantImages = ProductImage::query()
            ->whereIn('id', $products->flatMap(fn (Product $p) => $p->variants->pluck('image_id'))->filter()->unique()->values())
            ->get(['id', 'product_id', 'path', 'sizes'])->keyBy('id');

        $rows = $products->flatMap(function (Product $p) use ($variantImages) {
            $thumb = $p->primaryImage?->url('thumb');
            if ($p->isVariable()) {
                return $p->variants->map(fn ($v) => [
                    'product' => $p->id, 'variant' => $v->id, 'name' => $p->name.' — '.$v->title, 'sku' => $v->sku ?: $p->sku,
                    'price' => $v->price, 'stock' => $v->stock,
                    'thumb' => $v->image_id && isset($variantImages[$v->image_id]) ? $variantImages[$v->image_id]->url('thumb') : $thumb,
                ]);
            }

            return [[
                'product' => $p->id, 'variant' => null, 'name' => $p->name, 'sku' => $p->sku,
                'price' => $p->price, 'stock' => $p->track_stock ? $p->stock : null, 'thumb' => $thumb,
            ]];
        })->values();

        // A scanned or typed SKU that matches exactly: only that row, so Enter adds the right variation.
        $exact = $term !== '' ? $rows->filter(fn (array $r) => $r['sku'] !== null && strcasecmp($r['sku'], $term) === 0)->values() : collect();

        return $exact->count() === 1 ? $exact : $rows;
    }

    public function render(): View
    {
        return view('livewire.admin.orders.product-picker', ['rows' => $this->rows()]);
    }
}
