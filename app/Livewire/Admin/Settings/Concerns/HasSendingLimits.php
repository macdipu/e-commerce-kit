<?php

namespace App\Livewire\Admin\Settings\Concerns;

use App\Domain\Messaging\SendingLimits;
use App\Domain\Support\Money;
use Illuminate\Validation\Rule;

/**
 * Settings → SMS and Settings → Email: the limits of the account on the page, and what happens when a limit is reached.
 * Saved by the page's own save(), which checks the permission. Shown by <x-admin.account-limits> and <x-admin.sending-limits>.
 */
trait HasSendingLimits
{
    /** Limits of the account on the page; empty = no limit. */
    public string $limitDay = '';

    public string $limitWeek = '';

    public string $limitMonth = '';

    /** Day of the month the account's month starts. */
    public string $monthDay = '1';

    /** Price of one SMS, as typed. */
    public string $price = '';

    public string $whenFull = SendingLimits::SKIP;

    public string $waitHours = '24';

    /** Percent of every limit kept for codes (SMS) or password resets (email). */
    public string $reserve = '0';

    public string $warnAt = '80';

    public string $weekStart = '6';

    /** Money for all SMS of a month, as typed; empty = no budget. */
    public string $budget = '';

    public string $budgetDay = '1';

    abstract private function sendingLimits(): SendingLimits;

    private function showChoices(): void
    {
        $choice = fn (string $name): string => (string) $this->sendingLimits()->choice($name);
        $this->whenFull = $choice('limit_when_full');
        $this->waitHours = $choice('limit_wait_hours');
        $this->reserve = $choice('limit_reserve');
        $this->warnAt = $choice('limit_warn_at');
        $this->weekStart = $choice('limit_week_start');
        $this->budget = (int) $choice('budget_month') > 0 ? Money::toInput((int) $choice('budget_month')) : '';
        $this->budgetDay = $choice('budget_month_day');
    }

    /** @param array<string, mixed> $row */
    private function showLimits(array $row): void
    {
        $this->limitDay = (string) ($row['limit_day'] ?? '');
        $this->limitWeek = (string) ($row['limit_week'] ?? '');
        $this->limitMonth = (string) ($row['limit_month'] ?? '');
        $this->monthDay = (string) ($row['month_day'] ?? 1);
        $this->price = isset($row['price']) ? Money::toInput((int) $row['price']) : '';
    }

    /** @return array<string, list<mixed>> */
    private function limitRules(): array
    {
        $amount = ['nullable', 'regex:/^\d{1,6}(\.\d{1,2})?$/'];

        return [
            'limitDay' => ['nullable', 'integer', 'between:1,1000000'],
            'limitWeek' => ['nullable', 'integer', 'between:1,1000000'],
            'limitMonth' => ['nullable', 'integer', 'between:1,10000000'],
            'monthDay' => ['required', 'integer', 'between:1,28'],
            'price' => $amount,
            'whenFull' => ['required', Rule::in([SendingLimits::SKIP, SendingLimits::WAIT])],
            'waitHours' => ['required', 'integer', 'between:1,168'],
            'reserve' => ['required', 'integer', 'between:0,90'],
            'warnAt' => ['required', 'integer', 'between:1,100'],
            'weekStart' => ['required', Rule::in(array_map(strval(...), array_keys(SendingLimits::WEEK_STARTS)))],
            'budget' => $amount,
            'budgetDay' => ['required', 'integer', 'between:1,28'],
        ];
    }

    /** @return array<string, string> */
    private function limitMessages(): array
    {
        return [
            'limitDay.*' => 'Write a whole number, or leave it empty for no limit.',
            'limitWeek.*' => 'Write a whole number, or leave it empty for no limit.',
            'limitMonth.*' => 'Write a whole number, or leave it empty for no limit.',
            'monthDay.*' => 'Choose a day from 1 to 28.',
            'budgetDay.*' => 'Choose a day from 1 to 28.',
            'price.*' => 'Write it like 0.36, with at most two digits after the point.',
            'budget.*' => 'Write an amount like 100, or leave it empty for no budget.',
            'waitHours.*' => 'Choose from 1 to 168 hours (7 days).',
            'reserve.*' => 'Choose from 0 to 90 percent.',
            'warnAt.*' => 'Choose from 1 to 100 percent.',
        ];
    }

    /** @return array<string, int|null> what is saved with the account on the page */
    private function limitValues(): array
    {
        $number = fn (string $typed): ?int => (int) $typed > 0 ? (int) $typed : null;

        return [
            'limit_day' => $number($this->limitDay),
            'limit_week' => $number($this->limitWeek),
            'limit_month' => $number($this->limitMonth),
            'month_day' => (int) $this->monthDay,
            'price' => trim($this->price) === '' ? null : Money::toPoisha($this->price),
        ];
    }

    /** @return array<string, mixed> the shop-wide choices, for the settings and the activity log */
    private function choiceValues(): array
    {
        return [
            'limit_when_full' => $this->whenFull,
            'limit_wait_hours' => (int) $this->waitHours,
            'limit_reserve' => (int) $this->reserve,
            'limit_warn_at' => (int) $this->warnAt,
            'limit_week_start' => (int) $this->weekStart,
        ];
    }
}
