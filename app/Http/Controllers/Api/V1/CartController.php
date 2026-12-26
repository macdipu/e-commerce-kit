<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\CustomerApi\ApiRefusal;
use App\Domain\CustomerApi\Present;
use App\Domain\Wholesale\Wholesale;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * The app's cart, also without signing in. Every answer carries cart_token; the app keeps the newest one and sends it
 * as X-Cart-Token. Every answer is the whole cart, priced by the server.
 */
class CartController extends Controller
{
    public function __construct(private CartService $cart) {}

    public function show(): JsonResponse
    {
        return response()->json(['cart' => Present::cart($this->cart)]);
    }

    public function add(Request $request): JsonResponse
    {
        $in = $request->validate([
            'product_id' => ['required', 'integer'],
            'variant_id' => ['nullable', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:'.Wholesale::most()],
            'answers' => ['nullable', 'array', 'max:60'],
        ]);
        $product = Product::query()->visible()->with(Product::cardRelations())->find($in['product_id']);
        if (! $product) {
            throw new ApiRefusal(404, 'not_found', __('This product is no longer available.'));
        }
        $variant = isset($in['variant_id']) ? ProductVariant::query()->where('product_id', $product->id)->where('is_active', true)->find($in['variant_id']) : null;
        if (isset($in['variant_id']) && ! $variant) {
            throw new ApiRefusal(422, 'cannot_add', __('Please choose an option.'));
        }
        $quantity = (int) ($in['quantity'] ?? 1);
        $answers = $in['answers'] ?? [];
        $inCart = $product->isBooking() ? 0 : (int) $this->cart->current()?->items()->where('product_id', $product->id)->where('product_variant_id', $variant?->id)->sum('quantity');
        $line = CartService::price($product, $variant, $quantity, answers: $answers);
        // A missing option, answer or time is explained by add() below.
        if ($line->purchasable && (! $product->isBooking() || $line->booking)) {
            $this->enough($line, $inCart + $quantity);
        }
        try {
            $this->cart->add($product, $variant, $quantity, answers: $answers);
        } catch (InvalidArgumentException $e) {
            throw new ApiRefusal(422, 'cannot_add', $e->getMessage());
        }

        return $this->show()->setStatusCode(201);
    }

    public function update(Request $request, int $item): JsonResponse
    {
        $in = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:'.Wholesale::most()]]);
        $line = $this->line($item);
        if ($in['quantity'] > $line->quantity) { // fewer is always fine
            $this->enough($line, (int) $in['quantity']);
        }
        $this->cart->update($item, (int) $in['quantity']);

        return $this->show();
    }

    public function remove(int $item): JsonResponse
    {
        $this->line($item);
        $this->cart->remove($item);

        return $this->show();
    }

    public function clear(): JsonResponse
    {
        $this->cart->clear();

        return $this->show();
    }

    private function line(int $item): CartLine
    {
        return $this->cart->lines()->first(fn (CartLine $l) => $l->itemId === $item)
            ?? throw new ApiRefusal(404, 'not_found', __('This item is no longer in your cart.'));
    }

    private function enough(CartLine $line, int $wanted): void
    {
        if ($line->available !== null && $line->available < $wanted) {
            throw new ApiRefusal(422, 'not_enough_stock', $line->available > 0
                ? __('Only :count of “:name” left. Please reduce the quantity.', ['count' => $line->available, 'name' => $line->name()])
                : __('Sorry, this is out of stock.'), ['available' => $line->available]);
        }
    }
}
