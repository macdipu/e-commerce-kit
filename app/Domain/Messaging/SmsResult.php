<?php

namespace App\Domain\Messaging;

final class SmsResult
{
    /** @param array<string, mixed> $response provider response without secrets */
    public function __construct(
        public readonly bool $success,
        public readonly bool $retryable = false,
        public readonly ?string $error = null,
        public readonly array $response = [],
    ) {}

    public static function ok(array $response = []): self
    {
        return new self(true, false, null, $response);
    }

    public static function fail(string $error, bool $retryable = false, array $response = []): self
    {
        return new self(false, $retryable, $error, $response);
    }
}
