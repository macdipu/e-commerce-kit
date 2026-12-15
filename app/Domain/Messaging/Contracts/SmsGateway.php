<?php

namespace App\Domain\Messaging\Contracts;

use App\Domain\Messaging\SmsResult;

/**
 * An SMS provider. Implementations must never throw for provider errors —
 * return a failed SmsResult instead (network exceptions may be thrown and are
 * treated as retryable).
 */
interface SmsGateway
{
    /** Short machine name, e.g. "bulksmsbd" or "log". */
    public function key(): string;

    /** Is the gateway configured well enough to send? */
    public function isConfigured(): bool;

    /** @param string $phone normalised 01XXXXXXXXX */
    public function send(string $phone, string $message): SmsResult;
}
