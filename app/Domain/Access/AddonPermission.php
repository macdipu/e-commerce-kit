<?php

namespace App\Domain\Access;

/**
 * A permission that an add-on brings (registered with Hooks::permission()). It behaves like a
 * Permission case in the roles editor: value, label(), group().
 */
final class AddonPermission
{
    /** @param  list<Role>  $defaultRoles  roles that get it when it is first created (Super Admin always does) */
    public function __construct(
        public readonly string $value,
        private readonly string $label,
        private readonly string $group,
        public readonly array $defaultRoles = [],
    ) {}

    public function label(): string
    {
        return $this->label;
    }

    public function group(): string
    {
        return $this->group;
    }
}
