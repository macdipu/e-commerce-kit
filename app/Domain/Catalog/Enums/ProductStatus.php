<?php

namespace App\Domain\Catalog\Enums;

enum ProductStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft (hidden)',
            self::Active => 'Active (visible in store)',
            self::Archived => 'Archived',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'bg-stone-100 text-stone-600',
            self::Active => 'bg-brand-50 text-brand-700',
            self::Archived => 'bg-red-50 text-red-700',
        };
    }
}
