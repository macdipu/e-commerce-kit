<?php

namespace App\Domain\Fraud;

/** Delivery history of one phone number at one courier. Any field may be unknown. */
final class CourierRecord
{
    /**
     * @param  string|null  $label  the courier's own words for this customer, e.g. "Good customer"
     * @param  string|null  $level  good | ok | bad (the courier's own rating, when it gives one)
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly ?int $total,
        public readonly ?int $delivered,
        public readonly ?int $cancelled,
        public readonly ?int $successRatioBp,   // 0..10000
        public readonly ?int $fraudReports = null,
        public readonly array $raw = [],
        public readonly ?string $label = null,
        public readonly ?string $level = null,
    ) {}

    /** Build from counts; the ratio is worked out when there are parcels. */
    public static function fromCounts(int $total, int $delivered, ?int $fraudReports = null, ?string $label = null, ?string $level = null, array $raw = []): self
    {
        $total = max(0, $total);
        $delivered = max(0, min($delivered, $total));

        return new self($total, $delivered, $total - $delivered, $total > 0 ? (int) round($delivered * 10000 / $total) : null, $fraudReports, $raw, $label, $level);
    }

    public function hasHistory(): bool
    {
        return ($this->total ?? 0) > 0 || $this->successRatioBp !== null || $this->level === 'bad';
    }

    public function percent(): ?int
    {
        return $this->successRatioBp === null ? null : intdiv($this->successRatioBp, 100);
    }
}
