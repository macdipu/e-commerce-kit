<?php

namespace App\Domain\Catalog\Enums;

enum ProductType: string
{
    case Simple = 'simple';
    case Variable = 'variable';
    case Bundle = 'bundle';

    public function label(): string
    {
        return match ($this) {
            self::Simple => 'Simple product',
            self::Variable => 'Product with variations (size, weight…)',
            self::Bundle => 'Fixed bundle (combo of other products)',
        };
    }
}
