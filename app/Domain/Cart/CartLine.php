<?php

namespace App\Domain\Cart;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductVariant;
use Carbon\CarbonImmutable;

/** A priced cart line, built from the database (never from browser input). */
final class CartLine
{
    public function __construct(
        public readonly ?int $itemId,
        public readonly Product $product,
        public readonly ?ProductVariant $variant,
        public readonly int $quantity,
        public readonly int $unitPrice,
        public readonly ?int $compareAtPrice,
        public readonly ?int $available,   // null = unlimited
        public readonly bool $purchasable,  // false if hidden/deleted/inactive variant
        public readonly ?int $landingPageId = null, // priced with a landing-page offer
        /** @var array<int|string, string|list<string>> what the shopper answered: question id => text (OrderQuestions) */
        public readonly array $answerInput = [],
        /** @var list<array{id: int, question: string, answer: string}>|null the same in plain words */
        public readonly ?array $answers = null,
        public readonly int $extra = 0,     // chosen add-ons, already part of the unit price
        public readonly bool $wholesale = false, // a customer group's price: no offer or coupon comes off it
        /** @var array{booking_time_id: int, booked_from: CarbonImmutable, booked_until: CarbonImmutable, left: int, text: string}|null the chosen time of a service */
        public readonly ?array $booking = null,
    ) {}

    public function total(): int
    {
        return $this->unitPrice * $this->quantity;
    }

    public function name(): string
    {
        return $this->product->name;
    }

    public function variantTitle(): ?string
    {
        return $this->variant?->title;
    }

    /** The chosen variation's own photo, else the product's first photo. */
    public function photo(): ?ProductImage
    {
        return ($this->variant?->relationLoaded('image') ? $this->variant->image : null) ?? $this->product->primaryImage;
    }

    public function hasEnoughStock(): bool
    {
        return $this->available === null || $this->available >= $this->quantity;
    }

    public function key(): string
    {
        return $this->product->id.':'.($this->variant->id ?? 0);
    }
}
