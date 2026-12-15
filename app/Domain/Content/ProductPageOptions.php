<?php

namespace App\Domain\Content;

/**
 * What the product page shows (Settings → Storefront → Product page): which buy buttons,
 * and which extra blocks. Plain on/off settings with safe defaults (everything on, both
 * buttons), so a missing or odd saved value never breaks the page.
 */
final class ProductPageOptions
{
    /** Buy buttons choices: value => label. */
    public const BUTTONS = [
        'both' => 'Add to cart and Buy now',
        'buy' => 'Buy now only',
        'cart' => 'Add to cart only',
    ];

    /**
     * Blocks that can be switched off: key (setting storefront.product_<key>) => [label, help].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const PARTS = [
        'order_whatsapp' => ['Order on WhatsApp button', 'Needs a WhatsApp number in Business settings.'],
        'order_call' => ['Call for order button', 'Needs a phone number in Business settings.'],
        'bought_together' => ['Frequently bought together', 'Products often bought with this one.'],
        'bundles' => ['Bundle offers', 'Offers marked “Show on product pages”.'],
        'reviews' => ['Customer reviews tab', 'Reviews and the star rating under the name.'],
        'questions' => ['Questions tab', 'Customers ask, you answer.'],
        'related' => ['Related products', 'A row of similar products at the bottom.'],
    ];

    public static function buttons(): string
    {
        $value = settings('storefront.buy_buttons', 'both');

        return is_string($value) && isset(self::BUTTONS[$value]) ? $value : 'both';
    }

    public static function shows(string $part): bool
    {
        return isset(self::PARTS[$part]) && (bool) settings('storefront.product_'.$part, true);
    }
}
