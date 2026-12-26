<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Catalog\Models\Product;
use App\Domain\CustomerApi\ApiRefusal;
use App\Domain\CustomerApi\Present;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\Models\WishlistItem;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** The signed-in customer's wishlist, the same one as on the website. */
class WishlistController extends Controller
{
    /** As on the website (App\Http\Controllers\Storefront\WishlistController). */
    private const MAX = 60;

    public function __construct(private CustomerAccounts $accounts) {}

    public function index(): JsonResponse
    {
        $ids = WishlistItem::query()->where('customer_id', $this->me())->latest('id')->pluck('product_id');
        $products = Product::query()->visible()->whereIn('id', $ids)->forCards()->get()->sortBy(fn (Product $p) => $ids->search($p->id))->values();

        return response()->json(['products' => $products->map(Present::card(...))->all()]);
    }

    public function add(int $product): JsonResponse
    {
        if (! Product::query()->visible()->whereKey($product)->exists()) {
            throw new ApiRefusal(404, 'not_found', __('This product is no longer available.'));
        }
        $mine = WishlistItem::query()->where('customer_id', $this->me());
        if ((clone $mine)->where('product_id', '!=', $product)->count() >= self::MAX) {
            throw new ApiRefusal(422, 'wishlist_full', __('Your wishlist is full.'));
        }
        WishlistItem::query()->firstOrCreate(['customer_id' => $this->me(), 'product_id' => $product]);

        return $this->index();
    }

    public function remove(int $product): JsonResponse
    {
        WishlistItem::query()->where('customer_id', $this->me())->where('product_id', $product)->delete();

        return $this->index();
    }

    private function me(): int
    {
        return $this->accounts->current()->id ?? throw new ApiRefusal(401, 'signed_out', __('Please sign in.'));
    }
}
