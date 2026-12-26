<?php

namespace App\Domain\Messaging;

/** A place taken in an account's limits for one message. Given back when the message was not sent. */
final class SendingPlace
{
    public function __construct(
        public readonly string $account,
        public readonly string $day,
        public readonly int $units,
        public readonly int $cost,
    ) {}
}
