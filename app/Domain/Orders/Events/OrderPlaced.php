<?php

namespace App\Domain\Orders\Events;

use App\Domain\Orders\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired after an order is committed to the database. Listeners (SMS,
 * tracking, courier booking…) run after the transaction, never inside it.
 */
class OrderPlaced
{
    use Dispatchable;

    public function __construct(public readonly Order $order) {}
}
