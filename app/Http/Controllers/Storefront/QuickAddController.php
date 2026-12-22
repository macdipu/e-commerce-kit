<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Support\Money;
use App\Domain\Tracking\Tracking;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * "Add To Cart" / "Buy now" buttons on product cards. The browser only sends
 * which product; price and stock come from the database (CartService).
 * Products with options (size, weight) need a choice, so they go to the product page.
 */
class QuickAddController extends Controller
{
    public function __invoke(Request $request, CartService $cart): JsonResponse
    {
        $data = $request->validate(['product' => ['required', 'integer']]);
        $product = Product::query()->visible()->with(Product::cardRelations())->find($data['product']);

        if (! $product) {
            return response()->json(['message' => __('This product is no longer available.')], 404);
        }
        // Options to choose or questions to answer: on the product page.
        if ($product->isVariable() || $product->isWaitlist() || app(OrderQuestions::class)->forProduct($product)->isNotEmpty()) {
            return response()->json(['redirect' => $product->url()]);
        }
        if (! $product->inStock()) {
            return response()->json(['message' => __('Sorry, this is out of stock.')], 422);
        }

        try {
            $cart->add($product, null, 1);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $subtotal = $cart->subtotal();

        return response()->json([
            'count' => $cart->count(),
            'subtotal' => $subtotal,
            'subtotal_formatted' => Money::format($subtotal),
            'redirect' => $request->boolean('buy_now') ? route('checkout') : null,
            'message' => __('Added to cart.'),
            'track' => Tracking::shopEvent('AddToCart', [
                'value' => round($product->price / 100, 2),
                'items' => [Tracking::item(Tracking::itemIdFor($product, null), $product->name, $product->price, 1, null)],
            ]),
        ]);
    }
}
