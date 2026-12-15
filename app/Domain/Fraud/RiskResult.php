<?php

namespace App\Domain\Fraud;

final class RiskResult
{
    /**
     * @param  list<string>  $reasons  plain-language explanations for staff
     * @param  array<string, mixed>  $signals
     */
    public function __construct(
        public readonly int $score,
        public readonly RiskDecision $decision,
        public readonly array $reasons,
        public readonly array $signals,
        public readonly ?int $assessmentId = null,
    ) {}
}
