<?php

namespace App\Domain\Content;

/**
 * Footer and floating buttons on every shop page (Settings → Storefront → Footer & buttons).
 * On/off settings with safe defaults (everything shown). The bottom line with the copyright
 * and the "Powered by HelloSquare" credit always stays (NOTICE, AGPL-3.0 section 7(b)).
 */
final class ShopLayoutOptions
{
    /** Footer columns: key (setting storefront.footer_<key>) => label. */
    public const FOOTER_COLUMNS = [
        'about' => 'Logo, contact and social links',
        'information' => 'Information pages',
        'shop_by' => 'Shop by category',
        'support' => 'Support links',
        'policies' => 'Policy pages',
    ];

    /** Floating buttons: key (setting storefront.show_<key>) => [label, help]. */
    public const BUTTONS = [
        'floating_cart' => ['Floating cart button', 'The cart total on the right edge of the screen.'],
        'back_to_top' => ['Back to top button', 'Shown after scrolling down a long page.'],
    ];

    /** Full footer, or only its bottom line (copyright, credit and payment marks). */
    public static function fullFooter(): bool
    {
        return (bool) settings('storefront.footer_full', true);
    }

    public static function column(string $key): bool
    {
        return isset(self::FOOTER_COLUMNS[$key]) && self::fullFooter() && (bool) settings('storefront.footer_'.$key, true);
    }

    /** True when at least one footer column is shown. */
    public static function anyColumn(): bool
    {
        foreach (array_keys(self::FOOTER_COLUMNS) as $key) {
            if (self::column($key)) {
                return true;
            }
        }

        return false;
    }

    public static function button(string $key): bool
    {
        return isset(self::BUTTONS[$key]) && (bool) settings('storefront.show_'.$key, true);
    }
}
