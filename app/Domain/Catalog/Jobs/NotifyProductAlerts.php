<?php

namespace App\Domain\Catalog\Jobs;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\ProductAlerts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Runs after stock comes back or a product's pre-order settings change. */
class NotifyProductAlerts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public int $productId)
    {
        $this->afterCommit();
    }

    public function handle(ProductAlerts $alerts): void
    {
        $product = Product::withTrashed()->find($this->productId);
        if ($product) {
            $alerts->notify($product);
        }
    }
}
