<?php

namespace App\Domain\Access;

use App\Addons\Hooks;

/**
 * Every permission there is: the core's Permission cases plus those of installed add-ons.
 */
final class Permissions
{
    /** @return list<Permission|AddonPermission> */
    public static function all(): array
    {
        return [...Permission::cases(), ...array_values(app(Hooks::class)->permissions())];
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (Permission|AddonPermission $p) => $p->value, self::all());
    }

    public static function count(): int
    {
        return count(self::all());
    }
}
