<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\Models\WishlistItem;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The wishlist lives in the visitor's browser (localStorage, no account needed).
 * This returns the product cards for the saved ids. For signed-in shoppers the list is also
 * kept on the server (so it follows them to another phone and the shop can see it).
 */
class WishlistController extends Controller
{
    public function __invoke(Request $request): View
    {
        $ids = collect(explode(',', (string) $request->query('ids', '')))
            ->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->take(60)->values();

        $products = $ids->isEmpty() ? collect() : Product::query()->visible()->whereIn('id', $ids)->with(Product::cardRelations())->get()
            ->sortBy(fn (Product $p) => $ids->search($p->id))->values();

        return view('storefront.partials.wishlist-items', ['products' => $products]);
    }

    /**
     * Keep a signed-in shopper's wishlist on the server. "merge" (on page load) adds the browser's
     * ids to the saved ones; otherwise the browser's list replaces it. Returns the full list.
     */
    public function sync(Request $request, CustomerAccounts $accounts): JsonResponse
    {
        $customer = $accounts->current();
        if (! $customer) {
            return response()->json(['ids' => null]);
        }
        $data = $request->validate(['ids' => ['present', 'array', 'max:60'], 'ids.*' => ['integer', 'min:1'], 'merge' => ['boolean']]);
        $ids = collect($data['ids'])->map(fn ($id) => (int) $id)->unique()->take(60);
        $ids = Product::query()->whereIn('id', $ids)->pluck('id')->intersect($ids)->values();

        $saved = WishlistItem::query()->where('customer_id', $customer->id)->latest('id')->pluck('product_id');
        $final = ($request->boolean('merge') ? $ids->merge($saved) : $ids)->unique()->take(60)->values();

        WishlistItem::query()->where('customer_id', $customer->id)->whereNotIn('product_id', $final->all() ?: [0])->delete();
        foreach ($final->diff($saved) as $productId) {
            WishlistItem::query()->firstOrCreate(['customer_id' => $customer->id, 'product_id' => $productId]);
        }

        return response()->json(['ids' => $final->all()]);
    }
}
