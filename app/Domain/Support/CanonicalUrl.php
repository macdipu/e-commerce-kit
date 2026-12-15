<?php

namespace App\Domain\Support;

use Illuminate\Support\Facades\URL;

/**
 * Builds links with the shop's own saved address (APP_URL / Settings → Website)
 * instead of the address the visitor's request claims to be for.
 *
 * Why: a request can carry any "Host" name. Links that are emailed (password
 * reset) or cached for everyone (sitemap, product feed) must never be built
 * from it, or a stranger could make them point at their own website.
 */
final class CanonicalUrl
{
    /**
     * Run $callback with every generated URL using the shop's saved address.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function during(callable $callback): mixed
    {
        $root = rtrim((string) config('app.url'), '/');
        $host = (string) parse_url($root, PHP_URL_HOST);

        // No real address saved yet (fresh local copy): nothing safer to use.
        if ($host === '' || in_array($host, ['localhost', '127.0.0.1'], true)) {
            return $callback();
        }

        URL::forceRootUrl($root);
        URL::forceScheme((string) parse_url($root, PHP_URL_SCHEME) ?: 'https');
        try {
            return $callback();
        } finally {
            URL::forceRootUrl(null);
            URL::forceScheme(null);
        }
    }
}
