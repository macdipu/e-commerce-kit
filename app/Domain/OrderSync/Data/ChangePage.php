<?php

namespace App\Domain\OrderSync\Data;

/** One page of the order management system's change feed, oldest change first. */
final readonly class ChangePage
{
    /** @param  list<RemoteUpdate>  $updates */
    public function __construct(
        public array $updates,
        public ?string $nextCursor,
        public bool $hasMore,
    ) {}
}
