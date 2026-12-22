<?php

namespace App\Domain\Catalog\Enums;

enum DetailKind: string
{
    case Choice = 'choice';
    case Number = 'number';
    case YesNo = 'yesno';
    case Date = 'date';
    case Text = 'text';
    case Table = 'table';

    public function label(): string
    {
        return match ($this) {
            self::Choice => 'Pick from a list',
            self::Number => 'Number with a unit',
            self::YesNo => 'Yes or no',
            self::Date => 'Date',
            self::Text => 'Free text',
            self::Table => 'Table',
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
            self::Table => 'Size chart, Nutrition facts',
        };
    }

    /** Free text is never a filter ("Red" and "red " would become two choices); nobody filters by a date or a table. */
    public function canFilter(): bool
    {
        return ! in_array($this, [self::Text, self::Date, self::Table], true);
    }
}
