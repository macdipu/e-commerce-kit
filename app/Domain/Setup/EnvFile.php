<?php

namespace App\Domain\Setup;

use RuntimeException;

/** Reads and changes KEY=value lines in a .env file, quoting values safely. */
final class EnvFile
{
    public function __construct(private readonly string $path) {}

    public function get(string $key): ?string
    {
        if (! is_file($this->path)) {
            return null;
        }
        foreach (file($this->path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (! str_starts_with($line, $key.'=')) {
                continue;
            }
            $value = substr($line, strlen($key) + 1);
            if (strlen($value) >= 2 && $value[0] === "'" && str_ends_with($value, "'")) {
                return substr($value, 1, -1);
            }
            if (strlen($value) >= 2 && $value[0] === '"' && str_ends_with($value, '"')) {
                return strtr(substr($value, 1, -1), ['\\\\' => '\\', '\\"' => '"', '\\$' => '$']);
            }

            return $value;
        }

        return null;
    }

    /** @param array<string, string|bool|int|null> $values  null removes the line */
    public function set(array $values): void
    {
        $lines = is_file($this->path) ? (file($this->path, FILE_IGNORE_NEW_LINES) ?: []) : [];
        foreach ($values as $key => $value) {
            if (! preg_match('/^[A-Z][A-Z0-9_]*$/', $key)) {
                throw new RuntimeException("Bad .env key {$key}");
            }
            $lines = array_values(array_filter($lines, fn (string $l) => ! str_starts_with($l, $key.'=')));
            if ($value !== null) {
                $lines[] = $key.'='.self::quote($value);
            }
        }
        $tmp = $this->path.'.tmp';
        if (file_put_contents($tmp, implode("\n", $lines)."\n") === false || ! rename($tmp, $this->path)) {
            throw new RuntimeException('Could not write '.$this->path);
        }
        @chmod($this->path, 0640);
    }

    public static function quote(string|bool|int $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        $value = str_replace(["\r", "\n"], '', (string) $value);
        if ($value !== '' && preg_match('/^[A-Za-z0-9_.:\/@+-]+$/', $value)) {
            return $value;
        }
        // Single quotes are taken literally by Laravel's .env reader (no $ or \ surprises).
        if (! str_contains($value, "'")) {
            return "'".$value."'";
        }

        return '"'.strtr($value, ['\\' => '\\\\', '"' => '\\"', '$' => '\\$']).'"';
    }
}
