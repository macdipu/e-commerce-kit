<?php

namespace App\Domain\ShopTypes;

/**
 * Parts only some shops need, each with one switch (Settings → Shop setup). Off: its menu item, pages and
 * boxes are hidden, in the admin and in the shop. Nothing is deleted, so switching on again brings all back.
 * Only list a module here when it is built. Routes use the "module:<key>" middleware.
 * (Size charts were the first; since 2026-12-23 they are Table specifications, which every shop has.)
 */
class Modules
{
    /** @var array<string, array{name: string, about: string}> */
    public const LIST = [];

    /** @return array<string, array{name: string, about: string}> */
    public static function list(): array
    {
        return self::LIST;
    }

    public static function on(string $key): bool
    {
        return array_key_exists($key, self::list()) && (bool) settings('modules.'.$key, true);
    }

    /** Does the shop already have something in it? */
    public static function inUse(string $key): bool
    {
        return false;
    }
}
