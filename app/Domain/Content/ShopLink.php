<?php

namespace App\Domain\Content;

/** A link the owner typed: a page of this shop ("/shop") or a full web address. Never a script link. */
final class ShopLink
{
    public const MAX = 300;

    public const HELP = 'Use a page of this shop, such as /shop, or a full address starting with https://';

    /** The safe link, or null when it cannot be used. "www.example.com" gets https:// in front. */
    public static function clean(mixed $url): ?string
    {
        $url = is_string($url) ? trim($url) : '';
        if ($url === '' || mb_strlen($url) > self::MAX || preg_match('/[\s\\\\<>"\x00-\x1f]/u', $url) !== 0) {
            return null;
        }
        if (preg_match('#^/(?!/)#', $url)) {
            return $url;
        }
        if (preg_match('#^www\.#i', $url)) {
            $url = 'https://'.$url;
        }

        return preg_match('#^https?://[^/?\#]+#i', $url) && parse_url($url, PHP_URL_HOST) ? $url : null;
    }
}
