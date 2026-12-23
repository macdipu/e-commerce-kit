<?php

namespace App\Domain\Returns\Events;

use App\Domain\Returns\Models\CustomerRequest;
use Illuminate\Foundation\Events\Dispatchable;

/** Staff accepted or refused a customer's request (inside the transaction: queue work with afterCommit). */
class CustomerRequestAnswered
{
    use Dispatchable;

    public function __construct(public readonly CustomerRequest $request) {}
}
