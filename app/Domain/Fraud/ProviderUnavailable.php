<?php

namespace App\Domain\Fraud;

use RuntimeException;
use Throwable;

class ProviderUnavailable extends RuntimeException
{
    public function __construct(string $message, public readonly bool $quotaExceeded = false)
    {
        parent::__construct($message);
    }

    /**
     * A connection failure, told in words the owner can act on. A missing certificate list on
     * this server (cURL error 60/77) looks like "courier down" but is a server setting to fix.
     */
    public static function unreachable(string $courier, Throwable $e): self
    {
        $error = $e->getMessage();
        if (preg_match('/cURL error (60|77)\b|SSL certificate|unable to get local issuer/i', $error) === 1) {
            return new self("This server cannot make secure (HTTPS) connections, so it cannot reach {$courier}: PHP has no trusted certificate list. Set curl.cainfo in php.ini to a cacert.pem file (or ask your host), then try again.");
        }
        if (preg_match('/cURL error 28\b|timed out/i', $error) === 1) {
            return new self("{$courier} did not answer in time. Try again in a minute.");
        }

        return new self("{$courier} is not reachable.");
    }
}
