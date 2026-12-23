<?php

namespace App\Domain\Cart;

use App\Domain\Checkout\Models\OrderQuestion;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Wholesale\Wholesale;
use InvalidArgumentException;

/**
 * "Order again": puts the items of an earlier order in the cart, at today's price and stock. The caller has already
 * checked that the order is the visitor's. Nothing is ordered until they go through checkout.
 */
class OrderAgain
{
    public function __construct(private CartService $cart, private OrderQuestions $questions) {}

    /** @return array{added: int, left_out: list<string>} units added; names that are gone, or that came in fewer units */
    public function fill(Order $order): array
    {
        $order->loadMissing(['items.product.bundleItems.component', 'items.product.bundleItems.componentVariant', 'items.variant']);
        $added = 0;
        $leftOut = [];
        foreach ($order->items as $item) {
            $units = $this->add($item);
            $added += $units;
            if ($units < $item->quantity) {
                $leftOut[] = $item->name.($item->variant_title ? ' ('.$item->variant_title.')' : '');
            }
        }

        return ['added' => $added, 'left_out' => array_values(array_unique($leftOut))];
    }

    private function add(OrderItem $item): int
    {
        $product = $item->product;
        // A variation that was deleted since then: never quietly a different one.
        if (! $product || ($item->variant_title && ! $item->variant)) {
            return 0;
        }
        $now = CartService::price($product, $item->variant, 1);
        if (! $now->purchasable) {
            return 0;
        }
        $inCart = (int) $this->cart->current()?->items()->where('product_id', $product->id)->where('product_variant_id', $item->variant?->id)->sum('quantity');
        $units = min($item->quantity, Wholesale::most() - $inCart, $now->available === null ? PHP_INT_MAX : $now->available - $inCart);
        if ($units <= 0) {
            return 0;
        }
        try {
            $this->cart->add($product, $item->variant, $units, answers: $this->answers($item));
        } catch (InvalidArgumentException) {
            return 0; // a full cart, or a question that must be answered again on the product page
        }

        return $units;
    }

    /**
     * The earlier answers to the shop's questions that are still asked (a date is asked again: the old one has passed).
     *
     * @return array<int, string|list<string>>
     */
    private function answers(OrderItem $item): array
    {
        // "value" is the choice itself; the text also shows what it cost then.
        $old = collect($item->answers ?? [])->mapWithKeys(fn (array $a) => [$a['id'] => $a['value'] ?? $a['answer']]);

        return $this->questions->forProduct($item->product)
            ->filter(fn (OrderQuestion $q) => $q->kind !== 'date' && $old->has($q->id))
            ->mapWithKeys(fn (OrderQuestion $q) => [$q->id => $q->kind === 'yesno'
                ? (in_array($old[$q->id], ['Yes', __('Yes')], true) ? 'yes' : 'no') : $old[$q->id]])->all();
    }
}
