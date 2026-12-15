<?php

namespace App\Domain\Payments\Events;

use App\Domain\Orders\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

class RefundIssued
{
    use Dispatchable;

    public function __construct(public readonly Order $order, public readonly int $amount, public readonly string $refundRef) {}
}
