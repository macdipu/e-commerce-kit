<?php

namespace App\Livewire\Admin\Customers;

use App\Domain\Access\Permission as P;
use App\Domain\Cart\Models\Cart;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Models\WishlistItem;
use App\Livewire\Admin\Customers\Concerns\SendsCustomerSms;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * What signed-in shoppers have in their carts and wishlists right now (guests are not known, so they
 * are not listed). Useful for a friendly call, a message or an offer, and for deciding what to restock.
 * Prices shown are today's catalogue prices.
 */
#[Layout('layouts::admin')]
#[Title('Carts & wishlists')]
class CartsWishlists extends Component
{
    use SendsCustomerSms;
    use WithPagination;

    #[Url]
    public string $tab = 'carts';

    public function mount(): void
    {
        $this->authorize(P::ManageCustomers->value);
    }

    public function updatingTab(): void
    {
        $this->resetPage();
    }

    /**
     * Products saved by the most shoppers, with their stock right now.
     *
     * @return Collection<int, array{product: Product, savers: int, latest: Customer|null}>
     */
    private function mostWished(): Collection
    {
        $top = WishlistItem::query()->select('product_id', DB::raw('COUNT(*) AS savers'), DB::raw('MAX(id) AS last_id'))
            ->whereIn('product_id', Product::query()->select('id'))->groupBy('product_id')->orderByDesc('savers')->orderByDesc('last_id')->limit(10)->toBase()->get();
        $products = Product::query()->whereKey($top->pluck('product_id'))
            ->with(['bundleItems.component', 'bundleItems.componentVariant'])->get()->keyBy('id');
        $latest = WishlistItem::query()->whereKey($top->pluck('last_id'))->with('customer:id,name,phone')->get()->keyBy('product_id');

        $rows = [];
        foreach ($top as $row) {
            $product = $products->get($row->product_id);
            if ($product instanceof Product) {
                $rows[] = ['product' => $product, 'savers' => (int) $row->savers, 'latest' => $latest->get($row->product_id)?->customer];
            }
        }

        return collect($rows);
    }

    public function render(): View
    {
        $openCart = fn ($q) => $q->whereNotNull('customer_id')->whereHas('items')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));

        $carts = $this->tab === 'carts'
            ? Cart::query()->where($openCart)
                ->with(['customer:id,name,phone,avatar_path', 'items.product:id,name,slug,price,deleted_at', 'items.variant:id,title,price'])
                ->latest('updated_at')->paginate(10)
            : null;

        $wishlists = $this->tab === 'wishlists'
            ? Customer::query()->whereIn('id', WishlistItem::query()->select('customer_id'))
                ->addSelect(['wishlist_updated' => WishlistItem::query()->selectRaw('MAX(created_at)')->whereColumn('customer_id', 'customers.id')])
                ->with(['wishlistItems' => fn ($q) => $q->latest('id')->with('product:id,name,slug,price,deleted_at')])
                ->orderByDesc('wishlist_updated')->paginate(10)
            : null;

        return view('livewire.admin.customers.carts-wishlists', [
            'carts' => $carts,
            'wishlists' => $wishlists,
            'mostWished' => $this->mostWished(),
            'cartCount' => Cart::query()->where($openCart)->count(),
            'wishlistCount' => (int) WishlistItem::query()->select(DB::raw('COUNT(DISTINCT customer_id) as c'))->value('c'),
            'canSeePhone' => auth()->user()->can(P::ViewCustomerPhone->value),
        ]);
    }
}
