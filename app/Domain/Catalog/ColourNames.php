<?php

namespace App\Domain\Catalog;

/** Knows common colour names in English and Bangla, for the colour circles on the product page and filters. */
class ColourNames
{
    public const HEX = '/^#[0-9a-f]{6}$/i';

    private const OPTION_WORDS = ['colour', 'color', 'colours', 'colors', 'shade', 'রং', 'রঙ', 'কালার'];

    private const HEXES = [
        'red' => '#e02424', 'লাল' => '#e02424', 'maroon' => '#7f1d1d', 'মেরুন' => '#7f1d1d', 'wine' => '#722f37',
        'pink' => '#f472b6', 'গোলাপি' => '#f472b6', 'গোলাপী' => '#f472b6', 'magenta' => '#d6249f', 'peach' => '#ffcba4', 'coral' => '#ff7f50',
        'orange' => '#f97316', 'কমলা' => '#f97316', 'yellow' => '#facc15', 'হলুদ' => '#facc15', 'mustard' => '#d4a017',
        'gold' => '#d4af37', 'golden' => '#d4af37', 'সোনালি' => '#d4af37', 'সোনালী' => '#d4af37',
        'green' => '#16a34a', 'সবুজ' => '#16a34a', 'olive' => '#6b7a2b', 'mint' => '#98e4c1', 'lime' => '#84cc16', 'teal' => '#0d9488',
        'blue' => '#2563eb', 'নীল' => '#2563eb', 'navy' => '#1e2a5a', 'sky' => '#7dd3fc', 'আকাশি' => '#7dd3fc', 'আকাশী' => '#7dd3fc', 'turquoise' => '#40e0d0',
        'navy blue' => '#1e2a5a', 'sky blue' => '#7dd3fc', 'royal blue' => '#2546d8', 'light blue' => '#93c5fd', 'dark blue' => '#1e3a8a',
        'light green' => '#86efac', 'dark green' => '#14532d', 'bottle green' => '#0b4d3a', 'olive green' => '#6b7a2b', 'golden yellow' => '#f5b81c', 'light pink' => '#fbcfe8', 'hot pink' => '#ec2f8c', 'rose gold' => '#b76e79',
        'purple' => '#7e22ce', 'violet' => '#7c3aed', 'বেগুনি' => '#7e22ce', 'বেগুনী' => '#7e22ce', 'lavender' => '#c4b5fd',
        'brown' => '#7b4a2b', 'বাদামি' => '#7b4a2b', 'বাদামী' => '#7b4a2b', 'chocolate' => '#5c3317', 'coffee' => '#5b3a29', 'khaki' => '#c3b091', 'beige' => '#e8dcc0', 'cream' => '#fff6dc',
        'black' => '#111111', 'কালো' => '#111111', 'white' => '#ffffff', 'সাদা' => '#ffffff', 'off white' => '#f8f5ec',
        'grey' => '#8b8f95', 'gray' => '#8b8f95', 'ধূসর' => '#8b8f95', 'ash' => '#b2b6ba', 'silver' => '#c0c4c8', 'রুপালি' => '#c0c4c8',
    ];

    /** Is this option about colours ("Colour", "Color", "রং")? */
    public static function isColourOption(string $name): bool
    {
        return array_intersect(self::words($name), self::OPTION_WORDS) !== [];
    }

    /** "Red", "Dark blue", "লাল" => a colour code; null when no known colour is named, or several are. */
    public static function guess(string $value): ?string
    {
        $words = self::words($value);
        if ($hex = self::HEXES[implode(' ', $words)] ?? null) {
            return $hex;
        }
        $found = array_values(array_unique(array_intersect_key(self::HEXES, array_flip($words))));

        return count($found) === 1 ? $found[0] : null;
    }

    /** The code to show for a value: the owner's own choice, else a guess when the option is about colours. */
    public static function swatch(string $option, string $value, ?string $own): ?string
    {
        if ($own !== null && preg_match(self::HEX, $own)) {
            return strtolower($own);
        }

        return self::isColourOption($option) ? self::guess($value) : null;
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        // \p{M}: Bangla vowel signs belong to the word.
        return preg_split('/[^\p{L}\p{M}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
