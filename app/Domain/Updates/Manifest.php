<?php

namespace App\Domain\Updates;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * release-manifest.json lists every file of a release with its SHA-256, so the
 * updater knows which files are E-Commerce Kit's own (safe to replace or remove),
 * which ones the owner changed by hand, and never touches anything else.
 */
final class Manifest
{
    public const FILE = 'release-manifest.json';

    /** Never written by an update: the owner's settings, uploads, logs and own customisations. */
    public const PROTECTED = ['.env', 'storage/', 'custom/', 'public/storage/', 'public/custom/', 'bootstrap/cache/', self::FILE];

    /**
     * A file name from a manifest may be used as a path inside the shop folder only when it is a
     * plain relative path like "app/Models/User.php". Anything that could point somewhere else is
     * refused: a leading "/", a Windows drive ("C:"), a backslash, a hidden NUL byte, or a
     * "..", "." or empty part (which would also dodge the protected list, e.g. "./.env").
     */
    public static function isSafePath(string $path): bool
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\')
            || str_starts_with($path, '/') || preg_match('/\A[A-Za-z]:/', $path)) {
            return false;
        }
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return false;
            }
        }

        return true;
    }

    /**
     * The file names in a manifest's list that are not safe to use as paths (empty = all fine).
     *
     * @param  array<array-key, mixed>  $files
     * @return list<string>
     */
    public static function unsafePaths(array $files): array
    {
        return array_values(array_filter(array_map('strval', array_keys($files)), fn (string $path) => ! self::isSafePath($path)));
    }

    public static function isProtected(string $path): bool
    {
        foreach (self::PROTECTED as $rule) {
            if ($path === rtrim($rule, '/') || (str_ends_with($rule, '/') && str_starts_with($path, $rule))) {
                return true;
            }
        }

        return false;
    }

    /** @return array{version: string, php?: string, files: array<string, string>}|null */
    public static function load(string $root): ?array
    {
        $file = $root.'/'.self::FILE;
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($data) && isset($data['files']) && is_array($data['files']) ? $data : null;
    }

    /**
     * Hashes of every file under $root except protected paths (used when building a release).
     *
     * @return array<string, string>
     */
    public static function scan(string $root): array
    {
        $files = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if (! self::isProtected($path)) {
                $files[$path] = hash_file('sha256', $file->getPathname());
            }
        }
        ksort($files);

        return $files;
    }

    /** $php: lowest PHP version the release runs on (from composer.json), checked before installing. */
    public static function write(string $root, string $version, string $php = '8.3.0'): void
    {
        file_put_contents($root.'/'.self::FILE, json_encode(['version' => $version, 'php' => $php, 'files' => self::scan($root)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * E-Commerce Kit files changed by hand since the installed release (missing ones too).
     * Packages in vendor/ are skipped unless asked for (thousands of files, never edited by owners).
     *
     * @return list<string>
     */
    public static function modified(string $root, bool $withVendor = false): array
    {
        $manifest = self::load($root);
        if (! $manifest) {
            return [];
        }
        $changed = [];
        foreach ($manifest['files'] as $path => $hash) {
            if (! $withVendor && str_starts_with($path, 'vendor/')) {
                continue;
            }
            $full = $root.'/'.$path;
            if (! is_file($full) || hash_file('sha256', $full) !== $hash) {
                $changed[] = $path;
            }
        }

        return $changed;
    }
}
