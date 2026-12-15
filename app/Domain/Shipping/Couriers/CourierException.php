<?php

namespace App\Domain\Shipping\Couriers;

use RuntimeException;

/** A courier problem with a message staff can act on. */
class CourierException extends RuntimeException
{
    public static function unsupported(string $courier, string $what): self
    {
        return new self(ucfirst($courier).' does not support '.$what.' through its API. Please do it in the courier\'s merchant panel.');
    }

    public static function notConfigured(string $courier): self
    {
        return new self(ucfirst($courier).' is not set up. Add its API credentials in Settings → Couriers.');
    }
}
