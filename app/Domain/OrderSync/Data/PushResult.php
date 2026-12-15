<?php

namespace App\Domain\OrderSync\Data;

/** What the order management system answered when an order or checkout was sent. */
final readonly class PushResult
{
    public function __construct(
        public bool $ok,
        public ?string $remoteId = null,
        public ?string $remoteInvoice = null,
        public ?string $error = null,
        public bool $retryable = false,
        public ?int $retryAfterSeconds = null,
        public ?string $remoteStatus = null,
    ) {}

    public static function sent(?string $remoteId, ?string $remoteInvoice = null, ?string $remoteStatus = null): self
    {
        return new self(true, $remoteId, $remoteInvoice, remoteStatus: $remoteStatus);
    }

    /** Wrong keys, invalid data, limit reached: a retry gives the same answer. */
    public static function rejected(string $error): self
    {
        return new self(false, error: $error);
    }

    /** Busy, rate limited, server error: try again later. */
    public static function retryLater(string $error, ?int $after = null): self
    {
        return new self(false, error: $error, retryable: true, retryAfterSeconds: $after);
    }
}
