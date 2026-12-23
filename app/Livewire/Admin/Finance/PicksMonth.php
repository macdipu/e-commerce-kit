<?php

namespace App\Livewire\Admin\Finance;

use Carbon\CarbonImmutable;
use Livewire\Attributes\Url;

/** The month shown on a money page, as "2027-01". */
trait PicksMonth
{
    #[Url(except: '')]
    public string $month = '';

    /** Anything that is not a real month, or lies ahead, becomes this month. */
    protected function chosenMonth(): CarbonImmutable
    {
        $now = CarbonImmutable::now()->startOfMonth();
        if (preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/', $this->month, $m) !== 1) {
            return $now;
        }

        return $now->setDate((int) $m[1], (int) $m[2], 1)->min($now);
    }

    public function updatedMonth(): void
    {
        $this->month = $this->chosenMonth()->format('Y-m');
        $this->resetPage();
    }
}
