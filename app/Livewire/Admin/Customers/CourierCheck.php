<?php

namespace App\Livewire\Admin\Customers;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Customers\Models\Customer;
use App\Domain\Fraud\CourierHistoryService;
use App\Domain\Fraud\CourierRecord;
use App\Domain\Fraud\Models\BlocklistEntry;
use App\Domain\Fraud\Models\SteadfastAccount;
use App\Domain\Fraud\Models\TrustedPhone;
use App\Domain\Support\Phone;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * "Courier check": type any mobile number and see how that person behaved with couriers and with
 * this shop (parcels received vs refused), with a plain verdict and advice.
 */
#[Layout('layouts::admin')]
#[Title('Fraud check')]
class CourierCheck extends Component
{
    #[Url(as: 'phone', except: '')]
    public string $phone = '';

    public ?array $result = null;

    /** More than one number was found in pasted text: the person picks which one to check. */
    public array $found = [];

    public function mount(): void
    {
        $this->authorize(P::CheckCourierRecords->value);
        if ($this->phone !== '') {
            $this->check();
        }
    }

    public function check(): void
    {
        $this->run(false);
    }

    /** "Paste & search": take the clipboard text, find the mobile number in it and check it. */
    public function usePasted(string $text): void
    {
        $this->phone = mb_substr($text, 0, 2000);
        $this->run(false);
    }

    /** Check one of several numbers found in pasted text. */
    public function pick(string $phone): void
    {
        $this->phone = $phone;
        $this->run(false);
    }

    /** Optional reason saved with "Block this number" / "Mark as trusted". */
    public string $listNote = '';

    /**
     * The number on screen, checked again on the server (the result itself is browser state).
     * Blocking or trusting any number is allowed for this permission anyway (Settings → Fraud rules).
     */
    private function listPhone(): ?string
    {
        $this->authorize(P::ManageFraudRules->value);
        $phone = Phone::normalize((string) ($this->result['phone'] ?? $this->phone));
        if (! $phone) {
            $this->addError('phone', 'Check a mobile number first.');
        }

        return $phone;
    }

    /** Add the number to the shop blocklist: checkout then holds its orders for review. */
    public function blockNumber(AuditLogger $audit): void
    {
        $this->validate(['listNote' => ['nullable', 'string', 'max:200']]);
        if (! $phone = $this->listPhone()) {
            return;
        }
        TrustedPhone::query()->where('phone', $phone)->delete();
        $entry = BlocklistEntry::query()->firstOrCreate(['type' => 'phone', 'value' => $phone], [
            'reason' => trim($this->listNote) ?: 'Blocked from Fraud check', 'user_id' => auth()->id(),
        ]);
        $audit->log('blocklist.added', $entry, [], ['type' => 'phone', 'value' => Phone::mask($phone), 'reason' => $entry->reason, 'from' => 'fraud check']);
        $this->listNote = '';
        $this->dispatch('hs-toast', message: 'Number blocked. New orders from it wait for your review.');
        $this->refreshVerdict($phone);
    }

    public function unblockNumber(AuditLogger $audit): void
    {
        if (! $phone = $this->listPhone()) {
            return;
        }
        $entry = BlocklistEntry::query()->where('type', 'phone')->where('value', $phone)->first();
        if ($entry) {
            $audit->log('blocklist.removed', $entry, ['type' => 'phone', 'value' => Phone::mask($phone), 'reason' => $entry->reason], ['from' => 'fraud check']);
            $entry->delete();
        }
        $this->dispatch('hs-toast', message: 'Number removed from the blocklist.');
        $this->refreshVerdict($phone);
    }

    /** Trust the number: checkout lets it through as normal cash on delivery. */
    public function trustNumber(AuditLogger $audit): void
    {
        $this->validate(['listNote' => ['nullable', 'string', 'max:200']]);
        if (! $phone = $this->listPhone()) {
            return;
        }
        if (BlocklistEntry::query()->where('type', 'phone')->where('value', $phone)->exists()) {
            $this->addError('listNote', 'This number is blocked. Unblock it first.');

            return;
        }
        $trusted = TrustedPhone::query()->updateOrCreate(['phone' => $phone], ['note' => trim($this->listNote) ?: null, 'user_id' => auth()->id()]);
        $audit->log('fraud.number_trusted', $trusted, [], ['phone' => Phone::mask($phone), 'note' => $trusted->note]);
        $this->listNote = '';
        $this->dispatch('hs-toast', message: 'Number marked as trusted.');
        $this->refreshVerdict($phone);
    }

    public function untrustNumber(AuditLogger $audit): void
    {
        if (! $phone = $this->listPhone()) {
            return;
        }
        $trusted = TrustedPhone::query()->where('phone', $phone)->first();
        if ($trusted) {
            $audit->log('fraud.number_untrusted', $trusted, ['phone' => Phone::mask($phone)], []);
            $trusted->delete();
        }
        $this->dispatch('hs-toast', message: 'Number is no longer trusted.');
        $this->refreshVerdict($phone);
    }

    /** Show the new blocked / trusted state from saved courier answers (no courier is asked). */
    private function refreshVerdict(string $phone): void
    {
        $service = app(CourierHistoryService::class);
        $providers = rescue(fn () => $service->providers(), []);
        $this->phone = $phone;
        $this->result = $this->summarise($phone, $providers === [], $service->lookup($phone, $providers, false));
    }

    /** Ask the couriers again instead of using saved answers. */
    public function refresh(): void
    {
        $this->run(true);
    }

    private function run(bool $fresh): void
    {
        $this->authorize(P::CheckCourierRecords->value);
        $this->result = null;
        $this->found = [];
        $this->resetErrorBag();
        // A typed number, or a number inside pasted text (address, chat message, order note).
        $phone = Phone::normalize($this->phone);
        if (! $phone) {
            $numbers = Phone::extractAll($this->phone);
            if (count($numbers) > 1) {
                $this->found = array_slice($numbers, 0, 6);

                return;
            }
            $phone = $numbers[0] ?? null;
        }
        if (! $phone) {
            $this->addError('phone', trim($this->phone) === ''
                ? 'Type or paste a mobile number, e.g. 01712345678.'
                : 'No Bangladeshi mobile number found. Check the number, e.g. 01712345678.');

            return;
        }
        $this->phone = $phone;

        // Only a guard against a stuck button or script; saved answers already keep courier checks low.
        $limiter = 'courier-check:'.auth()->id();
        if (RateLimiter::tooManyAttempts($limiter, 30)) {
            $this->addError('phone', 'Too many checks. Please wait '.RateLimiter::availableIn($limiter).' seconds.');

            return;
        }
        RateLimiter::hit($limiter, 60);

        $service = app(CourierHistoryService::class);
        try {
            $providers = $service->providers();
            $lookup = $service->lookup($phone, $providers, $fresh);
        } catch (\Throwable $e) {
            // Last guard (e.g. a broken courier setting): show an error, never a broken page.
            report($e);
            $this->addError('phone', 'Something went wrong while checking the couriers. Please try again.');

            return;
        }
        app(AuditLogger::class)->log('customer.courier_checked', null, [], ['phone' => Phone::mask($phone), 'fresh' => $fresh]);

        $this->result = $this->summarise($phone, $providers === [], $lookup);

        // Low success rate or fraud reports: the page shakes and phones vibrate so nobody misses it.
        if ($this->result['verdict'][1] === 'red' || $this->result['reports'] > 0) {
            $this->dispatch('fraud-alarm');
        }
    }

    /** A courier's "not available" reason in a few words for this page. */
    private static function shortReason(string $reason): string
    {
        $reason = trim(str_replace('(paused, will try again later)', '', $reason));

        return match (true) {
            $reason === '' => 'Not available right now.',
            str_starts_with($reason, CourierHistoryService::ERROR_REASON) => 'Error. Try again later.',
            str_contains($reason, 'used their searches') || str_contains($reason, 'too many') => 'Daily limit used up. Back tomorrow.',
            str_contains($reason, 'not reachable') || str_contains($reason, 'not answering') || str_contains($reason, 'did not answer') => 'Not answering. Try again later.',
            str_contains($reason, 'did not accept') || str_contains($reason, 'refused the sign-in') => 'Login failed. Check Settings → Courier records.',
            default => $reason,
        };
    }

    /**
     * @param  array{records: array<string, CourierRecord>, unavailable: list<string>, reasons: array<string, string>, checked_at: array<string, Carbon>, saved?: array<string, bool>}  $lookup
     * @return array<string, mixed>
     */
    private function summarise(string $phone, bool $noSources, array $lookup): array
    {
        $rows = [];
        $total = 0;
        $delivered = 0;
        $bad = false;
        $reports = 0;
        $customerName = null;
        foreach ($lookup['records'] as $key => $record) {
            if ($customerName === null && is_string($record->raw['customer_name'] ?? null) && $record->raw['customer_name'] !== '') {
                $customerName = ['name' => $record->raw['customer_name'], 'from' => CourierHistoryService::NAMES[$key] ?? $key];
            }
            $rows[] = [
                'key' => $key,
                'name' => CourierHistoryService::NAMES[$key] ?? $key,
                'total' => $record->total,
                'delivered' => $record->delivered,
                'cancelled' => $record->cancelled,
                'percent' => $record->percent(),
                'label' => $record->label,
                'level' => $record->level,
                'reports' => $record->fraudReports,
                'notes' => array_values(array_filter((array) ($record->raw['reports'] ?? []), 'is_array')),
                'estimated' => ! empty($record->raw['estimated']),
                'checked' => isset($lookup['checked_at'][$key]) ? $lookup['checked_at'][$key]->diffForHumans(short: true) : null,
                'saved' => ! empty($lookup['saved'][$key]),
            ];
            $reports += (int) ($record->fraudReports ?? 0);
            if ($record->total !== null && $record->delivered !== null) {
                $total += $record->total;
                $delivered += $record->delivered;
            }
            $bad = $bad || $record->level === 'bad' || ($record->fraudReports ?? 0) >= 3;
        }

        $customer = Customer::query()->where('phone', $phone)->first();
        $own = $customer ? [
            'id' => $customer->id,
            'orders' => $customer->orders_count,
            'delivered' => $customer->delivered_count,
            'returned' => $customer->returned_count,
            'cancelled' => $customer->cancelled_count,
            'percent' => $customer->deliverySuccessRate(),
        ] : null;
        $listed = BlocklistEntry::query()->where('type', 'phone')->where('value', $phone)->exists();
        $blocked = (bool) $customer?->is_blocked || $listed;
        $trusted = TrustedPhone::query()->with('user:id,name')->where('phone', $phone)->first();

        $allTotal = $total + ($own ? $own['delivered'] + $own['returned'] : 0);
        $allDelivered = $delivered + ($own['delivered'] ?? 0);
        $percent = $allTotal > 0 ? (int) floor($allDelivered * 100 / $allTotal) : null;

        $verdict = match (true) {
            $blocked => ['Blocked in your shop', 'red', 'On your blocklist. Do not send cash on delivery.'],
            $bad || ($percent !== null && $percent < 50) => ['High risk', 'red', 'Refuses many parcels. Take the delivery charge in advance.'],
            $reports > 0 => ['Be careful', 'amber', "Reported {$reports}× by other merchants. Call before sending."],
            $percent !== null && $percent < 70 => ['Be careful', 'amber', 'Refuses some parcels. Call to confirm.'],
            $percent !== null => ['Good customer', 'green', 'Receives most parcels. Safe to send.'],
            // Only when NO courier answered: one courier down while others answered is not "could not check".
            $lookup['records'] === [] && $lookup['unavailable'] !== [] => ['Could not check right now', 'amber', 'Couriers did not answer. Try again in a few minutes.'],
            default => ['No delivery record found', 'stone', 'Probably a new customer. Call to confirm big orders.'],
        };

        // Answers taken from the saved copy (kept CourierHistoryService::cacheDays() days) instead of asking the couriers now.
        $savedKeys = array_keys(array_filter((array) ($lookup['saved'] ?? [])));
        $savedAt = collect($savedKeys)->map(fn ($k) => $lookup['checked_at'][$k] ?? null)->filter()->sort()->first();

        return [
            'phone' => $phone,
            'customerName' => $customerName,
            'cache' => [
                'count' => count($savedKeys),
                'all' => $savedKeys !== [] && count($savedKeys) === count($rows),
                'ago' => $savedAt?->diffForHumans(),
                'at' => $savedAt?->format('j M Y, g:i a'),
                'names' => array_map(fn ($k) => CourierHistoryService::NAMES[$k] ?? $k, $savedKeys),
                'days' => CourierHistoryService::cacheDays(),
            ],
            'rows' => $rows,
            'unavailable' => array_map(fn ($k) => ['key' => $k, 'name' => CourierHistoryService::NAMES[$k] ?? $k, 'reason' => self::shortReason($lookup['reasons'][$k] ?? '')], $lookup['unavailable']),
            'noSources' => $noSources,
            'own' => $own,
            'total' => $allTotal,
            'delivered' => $allDelivered,
            'percent' => $percent,
            'verdict' => $verdict,
            'reports' => $reports,
            'listed' => $listed,
            'trusted' => $trusted ? ['by' => $trusted->user?->name, 'at' => $trusted->created_at?->format('d M Y'), 'note' => $trusted->note] : null,
        ];
    }

    public function render(): View
    {
        // Before any check, the empty table lists the couriers that will be asked (no courier is called).
        $couriers = $this->result === null
            ? array_values(array_unique(array_map(
                fn ($p) => CourierHistoryService::NAMES[$p->key()] ?? $p->key(),
                rescue(fn () => app(CourierHistoryService::class)->providers(), []),
            )))
            : [];

        return view('livewire.admin.customers.courier-check', [
            'couriers' => $couriers,
            'canSetUp' => auth()->user()?->can(P::ManageFraudRules->value) ?? false,
            'canSeeCustomer' => auth()->user()?->can(P::ManageCustomers->value) ?? false,
            'canManageList' => auth()->user()?->can(P::ManageFraudRules->value) ?? false,
            // Steadfast searches left today across the saved accounts (from Steadfast's own last answers; no call made).
            'steadfast' => SteadfastAccount::usageToday(),
        ]);
    }
}
