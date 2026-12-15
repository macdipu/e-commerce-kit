<?php

namespace App\Domain\Landing;

use App\Domain\Support\HtmlSanitizer;

/**
 * Cleans the data of one landing block before it is saved or shown in the builder's
 * live preview: only registered fields are kept, rich text is sanitised, toggles become
 * true/false, values in the wrong shape (a colour, a photo path) are dropped, and list
 * rows nobody filled in are removed. Never trusts what the browser sent.
 */
final class SectionData
{
    /** @return array<string, mixed> */
    public static function clean(string $type, array $data): array
    {
        $clean = [];
        foreach (SectionTypes::all()[$type]['fields'] ?? [] as $name => $field) {
            $clean[$name] = $field['type'] === 'list'
                ? self::cleanList($field['fields'], $data[$name] ?? [])
                : self::cleanValue($field, $data[$name] ?? null);
        }
        $design = is_array($data['design'] ?? null) ? $data['design'] : [];
        foreach (SectionTypes::design() as $name => $field) {
            $clean['design'][$name] = self::cleanValue($field, $design[$name] ?? null);
        }

        return $clean;
    }

    /** Remove list rows with nothing typed or uploaded (a chosen icon alone does not count). */
    public static function pruneEmptyRows(string $type, array $data): array
    {
        foreach (SectionTypes::all()[$type]['fields'] ?? [] as $name => $field) {
            if ($field['type'] === 'list' && is_array($data[$name] ?? null)) {
                $data[$name] = array_values(array_filter($data[$name], fn ($row) => ! self::isEmptyRow($field['fields'], (array) $row)));
            }
        }

        return $data;
    }

    /** @param array<string, array<string, mixed>> $fields */
    private static function isEmptyRow(array $fields, array $row): bool
    {
        foreach ($fields as $name => $field) {
            if (! in_array($field['type'], ['select', 'toggle'], true) && trim((string) ($row[$name] ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }

    /** @param array<string, array<string, mixed>> $fields */
    private static function cleanList(array $fields, mixed $rows): array
    {
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (! is_array($row) || self::isEmptyRow($fields, $row)) {
                continue;
            }
            $clean = [];
            foreach ($fields as $name => $field) {
                $clean[$name] = self::cleanValue($field, $row[$name] ?? null);
            }
            $out[] = $clean;
        }

        return $out;
    }

    /** @param array<string, mixed> $field */
    private static function cleanValue(array $field, mixed $value): mixed
    {
        if (is_array($value) || is_object($value)) {
            $value = null;
        }
        $string = trim((string) $value);

        return match ($field['type']) {
            'html' => HtmlSanitizer::clean((string) $value),
            'toggle' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'select' => array_key_exists($string, $field['options']) ? $string : (string) array_key_first($field['options']),
            'color' => preg_match(SectionTypes::COLOR_PATTERN, $string) ? strtolower($string) : (string) ($field['default'] ?? ''),
            'image' => preg_match(SectionTypes::IMAGE_PATTERN, $string) ? $string : '',
            'video' => preg_match(SectionTypes::VIDEO_PATTERN, $string) ? $string : '',
            'url' => str_starts_with($string, 'https://') ? mb_substr($string, 0, 255) : '',
            default => mb_substr($string, 0, (int) ($field['max'] ?? 20000)),
        };
    }
}
