<?php

namespace App\Domain\Catalog\Exceptions;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use RuntimeException;

class InsufficientStock extends RuntimeException
{
    public function __construct(
        public readonly Product $product,
        public readonly ?ProductVariant $variant,
        public readonly int $available,
        public readonly int $requested,
    ) {
        $name = $product->name.($variant ? ' ('.$variant->title.')' : '');
        parent::__construct("Only {$available} left of {$name}; {$requested} requested.");
    }
}
