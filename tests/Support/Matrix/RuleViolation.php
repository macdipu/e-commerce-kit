<?php

namespace Tests\Support\Matrix;

use RuntimeException;

/** A pricing-matrix rule that did not hold for one combination. */
final class RuleViolation extends RuntimeException
{
    /** @param array<string, string> $combination */
    public function __construct(public readonly string $rule, public readonly array $combination, string $detail)
    {
        parent::__construct('Rule broken: '.$rule.' — '.$detail.' — combination: '.MatrixGenerator::describe($combination));
    }
}
