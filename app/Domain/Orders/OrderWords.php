<?php

namespace App\Domain\Orders;

/**
 * The shop's own order labels ("Gift packed") and cancel reasons, set in Settings → Order management.
 * Labels only sit beside the order's status: they never move stock, money or the order steps.
 */
final class OrderWords
{
    public const LABELS = 'orders.labels';

    public const REASONS = 'orders.cancel_reasons';

    public const MAX = 20;

    public const MAX_LENGTH = 40;

    public const DEFAULT_REASONS = ['Customer asked', 'Out of stock', 'Fake order', 'Wrong address'];

    /** @return list<string> */
    public static function labels(): array
    {
        return self::clean(settings(self::LABELS));
    }

    /** @return list<string> the shop's own reasons; the usual four until the owner changes them */
    public static function reasons(): array
    {
        $saved = settings(self::REASONS);

        return is_array($saved) ? self::clean($saved) : self::DEFAULT_REASONS;
    }

    /** @return list<string> short plain texts, each once */
    public static function clean(mixed $raw): array
    {
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $text) {
            $text = is_string($text) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags($text))), 0, self::MAX_LENGTH) : '';
            if ($text !== '' && ! in_array(mb_strtolower($text), array_map('mb_strtolower', $out), true)) {
                $out[] = $text;
            }
        }

        return array_slice($out, 0, self::MAX);
    }
}
