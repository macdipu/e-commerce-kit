<?php

namespace App\Domain\Promotions;

use App\Domain\Cart\CartLine;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Shipping\Models\DeliveryZone;
use Illuminate\Support\Collection;

/** The full price breakdown of a cart or order. All amounts in poisha. */
final class Quote
{
    /**
     * @param  Collection<int, CartLine>  $lines
     * @param  list<array{type: string, label: string, amount: int, promotion_id?: int, coupon_id?: int}>  $discounts
     */
    public function __construct(
        public readonly Collection $lines,
        public readonly int $subtotal,
        public readonly array $discounts,
        public readonly int $discountTotal,
        public readonly bool $freeDelivery,
        public readonly ?int $deliveryCharge, // null when no address yet
        public readonly ?DeliveryZone $zone,
        public readonly ?Coupon $coupon,
        public readonly ?string $couponError,
        public readonly int $giftCharge = 0,
    ) {}

    public function total(): int
    {
        return max(0, $this->subtotal - $this->discountTotal + (int) $this->deliveryCharge + $this->giftCharge);
    }
}
