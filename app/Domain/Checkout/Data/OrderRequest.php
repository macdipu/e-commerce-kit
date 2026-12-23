<?php

namespace App\Domain\Checkout\Data;

use App\Domain\Handover\Handover;

/**
 * Everything needed to place an order. Built from VALIDATED input only.
 * `items` carries product/variation/quantity — never prices.
 */
final class OrderRequest
{
    /**
     * @param  list<array{product_id: int, variant_id: int|null, quantity: int, landing_page_id?: int|null, answers?: array<int|string, mixed>}>  $items
     * @param  array<string, string>|null  $billing
     * @param  array<string, mixed>  $trackingContext
     */
    public function __construct(
        public readonly string $checkoutToken,
        public readonly array $items,
        public readonly string $name,
        public readonly string $phone,
        public readonly string $address,
        public readonly ?int $districtId,
        public readonly ?int $thanaId,
        public readonly ?string $email = null,
        public readonly ?array $billing = null,
        public readonly ?string $note = null,
        public readonly string $paymentMethod = 'cod',
        public readonly string $source = 'web',
        public readonly ?int $createdBy = null,
        public readonly ?int $landingPageId = null,
        public readonly ?string $cartToken = null,
        public readonly array $trackingContext = [],
        public readonly ?int $deliveryChargeOverride = null,
        public readonly ?string $couponCode = null,
        public readonly ?int $riskScore = null,
        public readonly ?string $riskDecision = null,
        public readonly ?int $riskAssessmentId = null,
        public readonly bool $phoneVerified = false,
        public readonly bool $awaitingPayment = false,
        /** Staff orders only: a discount the staff member gave by hand, in poisha (checked for permission by the caller). */
        public readonly int $staffDiscount = 0,
        /** @var array<int|string, mixed> the owner's own checkout questions: question id => answer */
        public readonly array $answers = [],
        /** Wrap it as a gift; the price is added on the server (GiftWrap). */
        public readonly bool $gift = false,
        public readonly ?string $giftMessage = null,
        /** Handover::DELIVERY or another way the customer gets it; checked again in PlaceOrder. */
        public readonly string $handover = Handover::DELIVERY,
        /** The time the customer chose (a TimeSlots key), or null for as soon as possible. */
        public readonly ?string $slot = null,
        /** Table orders: from the server's own session or a staff member, never from the browser. */
        public readonly ?int $tableId = null,
        /** The customer says they are old enough for what they buy (products with an age limit). */
        public readonly bool $ageConfirmed = false,
    ) {}
}
