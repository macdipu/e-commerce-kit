<?php

namespace App\Domain\Catalog\Enums;

enum DetailKind: string
{
    case Choice = 'choice';
    case Number = 'number';
    case YesNo = 'yesno';
    case Date = 'date';
    case Text = 'text';

    public function label(): string
    {
        return match ($this) {
            self::Choice => 'Pick from a list',
            self::Number => 'Number with a unit',
            self::YesNo => 'Yes or no',
            self::Date => 'Date',
            self::Text => 'Free text',
        };
    }

    /** A one-line example for the owner choosing how a specification is answered. */
    public function example(): string
    {
        return match ($this) {
            self::Choice => 'Condition → New, or Skin type → Oily + Dry',
            self::Number => 'Weight → 500 g, RAM → 8 GB',
            self::YesNo => 'Organic → Yes',
            self::Date => 'Best before → 12 Mar 2027',
            self::Text => 'Ingredients → Honey, lemon',
        };
    }

    /** Free text is never a filter ("Red" and "red " would become two choices), and nobody filters by a date. */
    public function canFilter(): bool
    {
        return ! in_array($this, [self::Text, self::Date], true);
    }
}
