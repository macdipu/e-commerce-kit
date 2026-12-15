<?php

namespace App\Domain\Payments\Events;

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;

/** Fired after a verified payment is committed (SMS, Purchase tracking for prepaid orders…). */
class PaymentReceived
{
    use Dispatchable;

    public function __construct(public readonly Payment $payment, public readonly Order $order) {}
}
