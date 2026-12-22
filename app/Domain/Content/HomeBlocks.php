<?php

namespace App\Domain\Content;

/**
 * The owner's own home page sections (Settings → Storefront): a text, a photo or chosen products.
 * They sit in the same list as the built-in sections (HomeLayout) and move the same way.
 * Kept in one setting: ['own_ab12cd34' => ['kind' => 'text', 'title' => …], …].
 */
final class HomeBlocks
{
    public const KEY = 'storefront.home_blocks';

    public const MAX = 8;

    public const MAX_PRODUCTS = 12;

    public const BODY_MAX = 1000;

    public const KINDS = ['text' => 'Text', 'photo' => 'Photo', 'products' => 'Products I choose'];

    /** @return array<string, array{kind: string, title: string, body: string, button: string, url: string|null, image: string|null, products: list<int>, on: bool}> */
    public static function all(): array
    {
        return self::sanitize(settings(self::KEY));
    }

    public static function isKey(mixed $key): bool
    {
        return is_string($key) && preg_match('/^own_[a-z0-9]{8}$/', $key) === 1;
    }

    /** @return array<string, array{kind: string, title: string, body: string, button: string, url: string|null, image: string|null, products: list<int>, on: bool}> */
    public static function sanitize(mixed $raw): array
    {
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $key => $b) {
            if (! self::isKey($key) || ! is_array($b) || ! is_string($b['kind'] ?? null) || ! isset(self::KINDS[$b['kind']])) {
                continue;
            }
            $text = fn (string $field, int $max) => is_string($b[$field] ?? null) ? mb_substr(trim($b[$field]), 0, $max) : '';
            $out[$key] = [
                'kind' => $b['kind'],
                'title' => $text('title', HomeLayout::TITLE_MAX),
                'body' => $text('body', self::BODY_MAX),
                'button' => $text('button', 40),
                'url' => ShopLink::clean($b['url'] ?? null),
                'image' => is_string($b['image'] ?? null) && preg_match('#^storefront/[A-Za-z0-9/_\-]+\.[a-z]+$#', $b['image']) ? $b['image'] : null,
                'products' => array_slice(array_values(array_unique(array_map('intval', array_filter(is_array($b['products'] ?? null) ? $b['products'] : [], 'is_numeric')))), 0, self::MAX_PRODUCTS),
                'on' => (bool) ($b['on'] ?? true),
            ];
        }

        return array_slice($out, 0, self::MAX, true);
    }

    /** @param array{kind: string, title: string} $block */
    public static function label(array $block): string
    {
        return $block['title'] !== '' ? $block['title'] : self::KINDS[$block['kind']];
    }
}
