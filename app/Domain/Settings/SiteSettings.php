<?php

namespace App\Domain\Settings;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Str;
use Throwable;

/**
 * Settings that used to live only in .env and are now edited in the admin panel
 * (Settings → Website, Settings → Email). They are applied very early, before any
 * routes are registered, so the admin address and shop address take effect at once.
 * .env stays the fallback, so a fresh install works before anything is saved.
 */
class SiteSettings
{
    public const LOCALES = ['en' => 'English', 'bn' => 'বাংলা (Bangla)'];

    /** Paths the shop itself uses; the admin panel cannot live there. */
    public const RESERVED_PATHS = [
        'shop', 'category', 'products', 'robots.txt', 'sitemap.xml', 'feeds', 'pages', 'search', 'cart', 'checkout',
        'account', 'wishlist', 'track-order', 'order', 'landing', 'pay', 'webhooks', 'up', 'storage', 'build',
        'images', 'livewire', 'login', 'logout', 'register', 'install', 'well-known', 'api', 'custom',
    ];

    /** Called from AppServiceProvider before any service provider boots. */
    public static function apply(Application $app): void
    {
        if ($app['config']->get('hellosquare.setup')) {
            return; // web setup not finished: there is no database yet
        }
        try {
            $s = $app->make(SettingsRepository::class);
            $url = $s->get('site.url');
            $adminPath = $s->get('site.admin_path');
            $locale = $s->get('site.locale');
            $mail = $s->get('mail.mailer') === 'smtp' ? [
                'host' => $s->get('mail.host'), 'port' => $s->get('mail.port'), 'encryption' => $s->get('mail.encryption'),
                'username' => $s->get('mail.username'), 'password' => $s->get('mail.password'),
                'from_address' => $s->get('mail.from_address'), 'from_name' => $s->get('mail.from_name'),
                'reply_to' => $s->get('mail.reply_to'),
            ] : null;
        } catch (Throwable) {
            return; // no database yet (first install) or settings table missing
        }

        $config = $app['config'];
        if (is_string($url) && $url !== '') {
            $config->set('app.url', rtrim($url, '/'));
        }
        if (is_string($adminPath) && self::validAdminPath($adminPath)) {
            $config->set(['hellosquare.admin_path' => $adminPath, 'fortify.prefix' => $adminPath, 'fortify.home' => '/'.$adminPath]);
        }
        if (is_string($locale) && isset(self::LOCALES[$locale])) {
            $config->set(['app.locale' => $locale, 'hellosquare.shop_locale' => $locale]);
        } elseif ($config->get('hellosquare.shop_locale') === null) {
            $config->set('hellosquare.shop_locale', $config->get('app.locale'));
        }
        if ($mail && filled($mail['host'])) {
            $config->set([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.scheme' => $mail['encryption'] === 'ssl' ? 'smtps' : 'smtp',
                'mail.mailers.smtp.host' => $mail['host'],
                'mail.mailers.smtp.port' => (int) ($mail['port'] ?: 587),
                'mail.mailers.smtp.username' => $mail['username'] ?: null,
                'mail.mailers.smtp.password' => $mail['password'] ?: null,
            ]);
            if (filled($mail['from_address'])) {
                $config->set('mail.from.address', $mail['from_address']);
            }
            if (filled($mail['from_name'])) {
                $config->set('mail.from.name', $mail['from_name']);
            }
            if (filled($mail['reply_to'])) {
                $config->set('mail.reply_to', ['address' => $mail['reply_to'], 'name' => $mail['from_name'] ?: null]);
            }
        }
    }

    /** The shop's own language. (Admin pages change app.locale to the staff member's language while they run.) */
    public static function shopLocale(): string
    {
        return (string) (config('hellosquare.shop_locale') ?? config('app.locale'));
    }

    public static function validAdminPath(string $path): bool
    {
        return (bool) preg_match('/^[a-z0-9][a-z0-9-]{2,39}$/', $path) && ! in_array($path, self::RESERVED_PATHS, true);
    }

    /** Proves an address reaches this installation (compared by the domain check). */
    public static function installationId(): string
    {
        return Str::substr(hash_hmac('sha256', 'hellosquare-domain-check', (string) config('app.key')), 0, 24);
    }

    /** "https://Shop.com/" → "https://shop.com"; adds https:// when missing; null if not a web address. */
    public static function normaliseUrl(string $input): ?string
    {
        $input = trim($input);
        if ($input === '') {
            return null;
        }
        if (! preg_match('~^https?://~i', $input)) {
            $input = 'https://'.$input;
        }
        $parts = parse_url($input);
        if (! $parts || empty($parts['host']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }
        $host = strtolower($parts['host']);
        if (! preg_match('/^([a-z0-9-]+\.)+[a-z0-9-]{2,}$|^\d{1,3}(\.\d{1,3}){3}$|^localhost$/', $host)) {
            return null;
        }

        return strtolower($parts['scheme']).'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '').rtrim($parts['path'] ?? '', '/');
    }
}
