<?php

namespace App\Domain\Landing\Design;

/**
 * The result of checking an uploaded design file: problems that must be fixed before it
 * can be used, things we changed or want the owner to know, and the cleaned page.
 */
final class DesignReport
{
    /**
     * @param  list<string>  $errors  must be fixed (the file is not saved)
     * @param  list<string>  $notes  changed by us or worth knowing (the file is still usable)
     * @param  list<array{name: string, kind: string, shape: string, show: string, note: string}>  $slots
     */
    public function __construct(
        public readonly array $errors = [],
        public readonly array $notes = [],
        public readonly string $html = '',
        public readonly string $css = '',
        public readonly array $slots = [],
        public readonly bool $hasVideo = false,
    ) {}

    public function ok(): bool
    {
        return $this->errors === [];
    }

    /** A message the owner can paste to their AI so it repairs the file. */
    public function fixMessage(): string
    {
        $lines = ['The shop system checked your HTML file and found problems. Please fix them and give me the complete HTML file again, keeping everything else the same:', ''];
        foreach ($this->errors as $i => $error) {
            $lines[] = ($i + 1).'. '.$error;
        }

        return implode("\n", $lines);
    }
}
