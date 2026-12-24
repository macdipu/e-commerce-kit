<?php

namespace App\Domain\Updates;

/** E-Commerce Kit version numbers (MAJOR.MINOR.PATCH). The installed one is in the VERSION file. */
final class Version
{
    public static function current(?string $root = null): string
    {
        $file = ($root ?? base_path()).'/VERSION';

        return (is_file($file) ? self::normalise((string) file_get_contents($file)) : null) ?? '0.0.0';
    }

    /** "v1.2.3" → "1.2.3"; anything else (pre-releases too) → null. */
    public static function normalise(string $version): ?string
    {
        $version = ltrim(trim($version), 'vV');

        return preg_match('/^\d+\.\d+\.\d+$/', $version) ? $version : null;
    }

    public static function isNewer(string $candidate, string $current): bool
    {
        return version_compare($candidate, $current, '>');
    }

    /** A small fix of the same version line (1.4.2 → 1.4.3): safe to install automatically. */
    public static function isPatch(string $candidate, string $current): bool
    {
        [$a, $b] = explode('.', $candidate);
        [$c, $d] = explode('.', $current);

        return $a === $c && $b === $d && self::isNewer($candidate, $current);
    }
}
