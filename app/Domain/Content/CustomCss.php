<?php

namespace App\Domain\Content;

/**
 * The owner's own CSS for the shop (Settings → Storefront → Custom CSS).
 *
 * Safe by design: the text can never leave its <style> tag ("<" is removed), it is size
 * limited, it can be switched off without deleting it, and any page opened with
 * ?safe-mode=1 shows the shop without it (to fix a mistake that broke the look).
 */
final class CustomCss
{
    public const MAX = 20000;

    public const SAFE_MODE_PARAM = 'safe-mode';

    /** Clean text to store: no "<" (so no </style> or HTML), normal line ends, trimmed, size limited. */
    public static function clean(?string $css): string
    {
        $css = str_replace(["\r\n", "\r", '<', "\0"], ["\n", "\n", '', ''], (string) $css);

        return trim(mb_substr($css, 0, self::MAX));
    }

    /** The CSS to put on this page, or '' (off, empty, or safe mode asked for). */
    public static function forPage(): string
    {
        if (! (bool) settings('storefront.custom_css_enabled', true) || request()->boolean(self::SAFE_MODE_PARAM)) {
            return '';
        }
        $css = settings('storefront.custom_css');

        // Cleaned again on output, in case the value was changed outside the admin.
        return is_string($css) ? self::clean($css) : '';
    }
}
