<?php

namespace App\Domain\Catalog\Enums;

enum DetailKind: string
{
    case Choice = 'choice';
    case Number = 'number';
    case YesNo = 'yesno';
    case Text = 'text';

    public function label(): string
    {
        return match ($this) {
            self::Choice => 'Choices from a list',
            self::Number => 'Number',
            self::YesNo => 'Yes or no',
            self::Text => 'Free text',
        };
    }

    /** Free text is never a filter: "Red" and "red " would become two choices. */
    public function canFilter(): bool
    {
        return $this !== self::Text;
    }
}
