<?php

namespace App\Domain\Checkout;

/** Gift wrapping, one price per order (Settings → Delivery & checkout). Off until the owner switches it on. */
final class GiftWrap
{
    public const MAX_MESSAGE = 300;

    public static function enabled(): bool
    {
        return (bool) settings('checkout.gift_wrap', false);
    }

    /** Today's price in poisha; 0 = free. */
    public static function price(): int
    {
        return max(0, (int) settings('checkout.gift_price', 0));
    }

    public static function message(?string $text): ?string
    {
        $text = mb_substr(trim(strip_tags((string) $text)), 0, self::MAX_MESSAGE);

        return $text === '' ? null : $text;
    }
}
