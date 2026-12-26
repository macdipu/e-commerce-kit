<?php

namespace App\Domain\Resources;

/** The part of the shop a request belongs to, in words a shop owner knows. */
enum Area: string
{
    case Home = 'home';
    case Catalog = 'catalog';
    case Landing = 'landing';
    case Checkout = 'checkout';
    case Account = 'account';
    case Other = 'other';
    case Admin = 'admin';
    case Webhooks = 'webhooks';
    case Bots = 'bots';
    case Background = 'background';

    public function label(): string
    {
        return match ($this) {
            self::Home => 'Home page',
            self::Catalog => 'Products, categories and search',
            self::Landing => 'Landing pages',
            self::Checkout => 'Cart, checkout and payment',
            self::Account => 'Customer accounts',
            self::Other => 'Other shop pages',
            self::Admin => 'Admin panel (your team)',
            self::Webhooks => 'Messages from couriers and payment services',
            self::Bots => 'Search engines and bots',
            self::Background => 'Background jobs (SMS, e-mail, sync)',
        };
    }

    public static function fromPath(string $path, bool $bot = false): self
    {
        // The customer app asks for the same things under /api/v1.
        $path = trim((string) preg_replace('~^api/v\d+(/|$)~', '', trim($path, '/')), '/');
        $first = explode('/', $path)[0];
        $admin = trim((string) config('ecom.admin_path', 'admin'), '/');

        return match (true) {
            $path === $admin || str_starts_with($path, $admin.'/') || in_array($first, ['login', 'logout', 'two-factor-challenge'], true) => self::Admin,
            $first === 'webhooks' => self::Webhooks,
            $bot => self::Bots,
            $path === '' => self::Home,
            in_array($first, ['products', 'shop', 'category', 'categories', 'search', 'offers'], true) => self::Catalog,
            $first === 'landing' => self::Landing,
            in_array($first, ['cart', 'checkout', 'pay', 'payments', 'orders', 'order'], true) => self::Checkout,
            in_array($first, ['account', 'register', 'wishlist', 'track-order', 'forgot-password', 'auth', 'me'], true) => self::Account,
            default => self::Other,
        };
    }
}
