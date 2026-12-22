<?php

namespace App\Domain\Payments\Gateways;

use Illuminate\Http\Request;

/** A gateway whose notice service first asks the shop to confirm its notice address (bKash, through Amazon SNS). */
interface ConfirmsWebhookAddress
{
    /** True when the request was such a question (nothing else to process). */
    public function confirmWebhookAddress(Request $request): bool;
}
