<?php

namespace App\Domain\Counter;

/**
 * What the cashier entered. Prices, offers and the total are never taken from here:
 * SellAtCounter works them out again from the catalog.
 */
final readonly class CounterSale
{
    /**
     * @param  list<array{product_id: int, variant_id: int|null, quantity: int, answers?: array<int|string, mixed>}>  $items
     * @param  string  $method  a key of SellAtCounter::METHODS
     * @param  int|null  $cashGiven  poisha the buyer handed over (cash only), to work out the change
     * @param  int  $staffDiscount  poisha; the caller checks the "Give staff discounts" permission
     */
    public function __construct(
        public string $token,
        public array $items,
        public string $method,
        public ?string $phone = null,
        public ?string $name = null,
        public ?int $cashGiven = null,
        public ?string $reference = null,
        public int $staffDiscount = 0,
    ) {}
}
