<?php

namespace App\Livewire\Storefront\Concerns;

use App\Domain\Cart\OrderAgain;
use App\Domain\Orders\Models\Order;

/** The "Order again" button. The component must first make sure the order is the visitor's. */
trait OrdersAgain
{
    protected function putInCart(Order $order): void
    {
        $result = app(OrderAgain::class)->fill($order);
        if ($result['added'] === 0) {
            $this->addError('again', __('These items cannot be ordered right now.'));

            return;
        }
        if ($result['left_out'] !== []) {
            session()->flash('cart_note', __('Not everything could be added: :items', ['items' => implode(', ', $result['left_out'])]));
        }
        $this->redirectRoute('cart');
    }
}
