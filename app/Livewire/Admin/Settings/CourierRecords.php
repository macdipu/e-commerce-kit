<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Fraud\CourierHistoryService;
use App\Domain\Fraud\Models\CourierHistory;
use App\Domain\Fraud\Models\SteadfastAccount;
use App\Domain\Fraud\Providers\SteadfastAppAccounts;
use App\Domain\Fraud\ProviderUnavailable;
use App\Domain\Settings\AppMode;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Shipping\CourierManager;
use App\Domain\Shipping\Couriers\CourierException;
use App\Domain\Shipping\Enums\ShipmentStatus;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Shipping\ShipmentService;
use App\Domain\Support\Phone;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Courier accounts used for customer fraud checks (Customers → Courier check and the checkout risk score).
 * One form with a courier dropdown adds an account; Steadfast takes several accounts (each has a small
 * daily limit), the other couriers one account each.
 */
#[Layout('layouts::admin')]
#[Title('Courier records')]
class CourierRecords extends Component
{
    use WithPagination;

    /** Statuses that no longer change (the scheduled sync skips them too). */
    private const FINAL = ['delivered', 'partial_delivered', 'returned', 'cancelled'];

    /** Parcels list filters (only for staff who can see orders). */
    public string $parcelSearch = '';

    public string $parcelCourier = '';

    public string $parcelStatus = '';

    public ?string $syncResult = null;

    public bool $syncOk = true;

    /** Dropdown order shown to the owner. */
    public const COURIERS = ['steadfast', 'pathao', 'carrybee'];

    public string $courier = 'steadfast';

    public string $login = '';

    public string $password = '';

    public bool $understood = false;

    /** row id ("steadfast-3" or "pathao") => [ok, message] */
    public array $notes = [];

    /** More settings */
    public bool $steadfastEnabled = false;

    public bool $mockEnabled = true;

    public int|string $cacheDays = CourierHistoryService::DEFAULT_CACHE_DAYS;

    public function mount(SettingsRepository $s): void
    {
        $this->authorize(P::ManageFraudRules->value);
        $this->understood = (bool) $s->get('fraud.merchant_login_understood', false);
        $this->steadfastEnabled = (bool) $s->get('fraud.steadfast_enabled', false);
        $this->mockEnabled = (bool) $s->get('fraud.mock_courier_enabled', true);
        $this->cacheDays = CourierHistoryService::cacheDays();
    }

    public function updatedCourier(): void
    {
        $this->resetErrorBag();
        $this->reset('login', 'password');
    }

    /** Add the account picked in the dropdown after checking that it can sign in (signing in uses no check). */
    public function addAccount(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageFraudRules->value);
        $this->validate(['courier' => ['required', Rule::in(self::COURIERS)]]);
        $this->login = $this->normalizeLogin($this->courier, $this->login);
        $steadfast = $this->courier === 'steadfast';
        $this->validate([
            'login' => array_merge(['required', 'string', 'max:190'], $steadfast ? ['email', 'unique:steadfast_accounts,email'] : []),
            'password' => ['required', 'string', 'max:190'],
        ], ['login.unique' => 'This Steadfast account is already added.'], ['login' => self::loginLabel($this->courier)]);

        if (! $steadfast && ! $this->understood) {
            $this->addError('understood', 'Please tick the box to confirm.');

            return;
        }
        if (! $this->allowTest()) {
            $this->addError('login', 'Please wait a minute before trying again.');

            return;
        }

        $steadfast ? $this->addSteadfast($audit) : $this->addMerchantLogin($s, $audit);
    }

    private function addSteadfast(AuditLogger $audit): void
    {
        $account = new SteadfastAccount(['email' => $this->login, 'password' => $this->password, 'is_active' => true]);
        try {
            $account->save();
            (new SteadfastAppAccounts)->testSignIn($account);
        } catch (ProviderUnavailable $e) {
            $account->delete();
            $this->addError('login', $e->getMessage());

            return;
        }
        $account->forceFill(['last_error' => null, 'exhausted_until' => null])->save();
        Cache::forget('courier-history-paused:steadfast');
        $audit->log('settings.steadfast_account_added', null, [], ['account' => $account->id]);
        $this->reset('login', 'password');
        $this->notes['steadfast-'.$account->id] = [true, 'Added. Signed in to Steadfast successfully.'];
    }

    private function addMerchantLogin(SettingsRepository $s, AuditLogger $audit): void
    {
        $key = $this->courier;
        try {
            CourierHistoryService::merchantLogin($key, $this->login, $this->password)->testSignIn();
        } catch (ProviderUnavailable $e) {
            $this->addError('login', $e->getMessage());

            return;
        }
        $s->setMany('fraud', ["{$key}_enabled" => true, "{$key}_login" => $this->login, 'merchant_login_understood' => true]);
        $s->set("fraud.{$key}_password", $this->password, secret: true);
        Cache::forget('courier-history-paused:'.$key);
        $audit->log('settings.courier_account_added', null, [], ['courier' => $key]);
        $this->reset('login', 'password');
        $this->notes[$key] = [true, 'Added. Signed in to '.CourierHistoryService::NAMES[$key].' successfully.'];
    }

    public function testAccount(string $key, ?int $id = null): void
    {
        $this->authorize(P::ManageFraudRules->value);
        $row = $id ? 'steadfast-'.$id : $key;
        if (! $this->allowTest()) {
            $this->notes[$row] = [false, 'Please wait a minute before testing again.'];

            return;
        }
        try {
            if ($key === 'steadfast') {
                $account = SteadfastAccount::query()->findOrFail($id);
                $signInWasFailing = $account->last_error !== null;
                (new SteadfastAppAccounts)->testSignIn($account);
                // A rest caused by a failed sign-in ends now; a rest because today's checks are used up does not.
                $account->forceFill(['last_error' => null] + ($signInWasFailing ? ['exhausted_until' => null] : []))->save();
            } else {
                abort_unless(in_array($key, self::COURIERS, true), 404);
                CourierHistoryService::merchantLogin($key)->testSignIn();
                Cache::forget('courier-history-paused:'.$key);
            }
            $this->notes[$row] = [true, 'Signed in to '.CourierHistoryService::NAMES[$key].' successfully.'];
        } catch (ProviderUnavailable $e) {
            $this->notes[$row] = [false, $e->getMessage()];
        }
    }

    public function toggleAccount(string $key, ?int $id = null): void
    {
        $s = app(SettingsRepository::class);
        $audit = app(AuditLogger::class);
        $this->authorize(P::ManageFraudRules->value);
        if ($key === 'steadfast') {
            $account = SteadfastAccount::query()->findOrFail($id);
            $account->forceFill(['is_active' => ! $account->is_active])->save();
            $on = $account->is_active;
        } else {
            abort_unless(in_array($key, self::COURIERS, true), 404);
            $on = ! $s->get("fraud.{$key}_enabled", false);
            $s->set("fraud.{$key}_enabled", $on);
        }
        Cache::forget('courier-history-paused:'.$key);
        $audit->log('settings.courier_account_'.($on ? 'resumed' : 'paused'), null, [], ['courier' => $key, 'account' => $id]);
    }

    public function removeAccount(string $key, ?int $id = null): void
    {
        $s = app(SettingsRepository::class);
        $audit = app(AuditLogger::class);
        $this->authorize(P::ManageFraudRules->value);
        if ($key === 'steadfast') {
            SteadfastAccount::query()->whereKey($id)->delete();
            unset($this->notes['steadfast-'.$id]);
        } else {
            abort_unless(in_array($key, self::COURIERS, true), 404);
            $s->setMany('fraud', ["{$key}_enabled" => false, "{$key}_login" => null]);
            $s->forget("fraud.{$key}_password");
            Cache::forget('courier-history-paused:'.$key);
            unset($this->notes[$key]);
        }
        $audit->log('settings.courier_account_removed', null, [], ['courier' => $key, 'account' => $id]);
    }

    public function saveMore(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageFraudRules->value);
        $this->validate(['cacheDays' => ['required', 'integer', 'min:1', 'max:90']]);
        $s->setMany('fraud', [
            'steadfast_enabled' => $this->steadfastEnabled,
            'mock_courier_enabled' => $this->mockEnabled,
            'courier_cache_days' => (int) $this->cacheDays,
        ]);
        Cache::forget('courier-history-paused:steadfast');
        $audit->log('settings.courier_records_updated', null, [], ['steadfast_api' => $this->steadfastEnabled, 'keep_days' => (int) $this->cacheDays]);
        $this->dispatch('hs-toast', message: 'Saved.');
    }

    public function updatedParcelSearch(): void
    {
        $this->resetPage('parcels');
    }

    public function updatedParcelCourier(): void
    {
        $this->resetPage('parcels');
    }

    public function updatedParcelStatus(): void
    {
        $this->resetPage('parcels');
    }

    /**
     * "Sync now": ask the couriers for the latest status of open parcels (the same work the
     * 30-minute schedule does, for up to 20 parcels not checked in the last 10 minutes).
     */
    public function syncNow(ShipmentService $service, AuditLogger $audit): void
    {
        $this->authorize(P::ManageFraudRules->value);
        $this->authorize(P::ManageOrders->value);
        $limiter = 'parcel-sync:'.auth()->id();
        if (RateLimiter::tooManyAttempts($limiter, 2)) {
            [$this->syncOk, $this->syncResult] = [false, 'Please wait a minute before syncing again.'];

            return;
        }
        RateLimiter::hit($limiter, 60);

        $parcels = Shipment::query()->where('is_active', true)->whereNotIn('status', self::FINAL)
            ->where('booked_at', '>', now()->subDays(30))
            ->where(fn ($q) => $q->whereNull('last_synced_at')->orWhere('last_synced_at', '<', now()->subMinutes(10)))
            ->orderBy('last_synced_at')->limit(20)->get();

        $ok = 0;
        $failed = 0;
        foreach ($parcels as $parcel) {
            try {
                $service->sync($parcel);
                $ok++;
            } catch (CourierException) {
                $parcel->forceFill(['last_synced_at' => now()])->save(); // try again later
                $failed++;
            }
        }
        $audit->log('shipments.synced_manually', null, [], ['checked' => $parcels->count(), 'failed' => $failed]);
        [$this->syncOk, $this->syncResult] = [$failed === 0, match (true) {
            $parcels->isEmpty() => 'Everything is up to date. Open parcels are also checked every 30 minutes.',
            $failed === 0 => "Updated {$ok} parcel(s).",
            default => "Updated {$ok} parcel(s); {$failed} could not be reached and will be tried again later.",
        }];
    }

    /** @return array{sent: int, delivered: int|null, cod: int} */
    private function parcelStats(): array
    {
        $recent = Shipment::query()->toBase()->where('booked_at', '>', now()->subDays(30))->whereIn('status', ['delivered', 'partial_delivered', 'returned'])
            ->selectRaw("sum(case when status in ('delivered', 'partial_delivered') then 1 else 0 end) as ok, count(*) as done")->first();

        return [
            'sent' => Shipment::query()->where('booked_at', '>=', now()->startOfMonth())->count(),
            'delivered' => (int) ($recent->done ?? 0) > 0 ? (int) round(100 * (int) $recent->ok / (int) $recent->done) : null,
            'cod' => (int) Shipment::query()->where('is_active', true)->whereNotIn('status', self::FINAL)->sum('cod_amount'),
        ];
    }

    public static function statusChip(ShipmentStatus $status): string
    {
        return match ($status) {
            ShipmentStatus::Delivered, ShipmentStatus::PartialDelivered => 'c-delivered',
            ShipmentStatus::Returned, ShipmentStatus::Cancelled => 'c-returned',
            ShipmentStatus::FailedAttempt => 'c-failed',
            ShipmentStatus::Pending => 'c-pending',
            ShipmentStatus::OnHold => 'c-hold',
            ShipmentStatus::Unknown => 'c-draft',
            default => 'c-shipped',
        };
    }

    public static function loginLabel(string $key): string
    {
        return $key === 'steadfast' ? 'email' : CourierHistoryService::merchantLogin($key, '', '')->loginLabel();
    }

    private function normalizeLogin(string $key, string $login): string
    {
        $login = trim($login);
        $label = self::loginLabel($key);
        // Carrybee signs in with a mobile number: accept +880…, 880… or 01….
        if ($label === 'mobile number' && $login !== '') {
            return Phone::normalize($login) ?? $login;
        }

        return $label === 'email' ? mb_strtolower($login) : $login;
    }

    private function allowTest(): bool
    {
        $limiter = 'courier-login-test:'.auth()->id();
        if (RateLimiter::tooManyAttempts($limiter, 6)) {
            return false;
        }
        RateLimiter::hit($limiter, 60);

        return true;
    }

    /** Every saved account, Steadfast first, as rows for the list. */
    private function accounts(): array
    {
        $rows = [];
        foreach (SteadfastAccount::query()->orderBy('id')->get() as $acc) {
            $left = $acc->checksLeftToday();
            [$status, $tone] = match (true) {
                ! $acc->is_active => ['Paused', 'muted'],
                $acc->last_error !== null => [$acc->last_error, 'bad'],
                $acc->isResting() => ['Limit used up · used again '.$acc->exhausted_until->copy()->timezone(config('app.timezone'))->format('j M, g:i A'), 'warn'],
                $left !== null => ["{$left} of ".($acc->daily_limit ?? '?').' searches left today', 'good'],
                default => ['Ready', 'good'],
            };
            $rows[] = ['row' => 'steadfast-'.$acc->id, 'key' => 'steadfast', 'id' => $acc->id, 'login' => $acc->email, 'active' => $acc->is_active, 'status' => $status, 'tone' => $tone];
        }
        foreach (self::COURIERS as $key) {
            if ($key === 'steadfast' || blank(settings("fraud.{$key}_login"))) {
                continue;
            }
            $active = (bool) settings("fraud.{$key}_enabled", false);
            $paused = Cache::get('courier-history-paused:'.$key);
            [$status, $tone] = match (true) {
                ! $active => ['Paused', 'muted'],
                filled($paused) => [(string) $paused, 'warn'],
                default => ['Connected · no daily limit'.self::countsNote($key), 'good'],
            };
            $rows[] = ['row' => $key, 'key' => $key, 'id' => null, 'login' => (string) settings("fraud.{$key}_login"), 'active' => $active, 'status' => $status, 'tone' => $tone];
        }

        return $rows;
    }

    /**
     * Pathao shows parcel counts to some merchant accounts and only a rating to others. The latest
     * saved answer tells the owner which kind this account is ("" until the first check).
     */
    private static function countsNote(string $key): string
    {
        if ($key !== 'pathao') {
            return '';
        }
        $last = CourierHistory::query()->where('provider', 'pathao')->latest('fetched_at')->limit(20)->get()
            ->first(fn ($r) => in_array(((array) $r->raw)['counts'] ?? null, ['shown', 'hidden'], true));

        return match (((array) $last?->raw)['counts'] ?? null) {
            'shown' => ' · this account gets parcel counts',
            'hidden' => ' · this account gets only a rating (count not available)',
            default => '',
        };
    }

    public function render(): View
    {
        $names = CourierHistoryService::NAMES;
        $parcels = null;
        if (auth()->user()?->can(P::ManageOrders->value)) {
            $term = trim($this->parcelSearch);
            $parcels = Shipment::query()->with('order:id,order_number')
                ->when($this->parcelCourier !== '', fn ($q) => $q->where('courier', $this->parcelCourier))
                ->when(ShipmentStatus::tryFrom($this->parcelStatus), fn ($q, $status) => $q->where('status', $status))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('consignment_id', 'like', '%'.$term.'%')
                    ->orWhere('tracking_code', 'like', '%'.$term.'%')
                    ->orWhereHas('order', fn ($o) => $o->where('order_number', 'like', '%'.ltrim($term, '#').'%'))))
                ->latest('booked_at')->latest('id')->paginate(10, pageName: 'parcels');
        }

        return view('livewire.admin.settings.courier-records', [
            'names' => $names,
            'couriers' => array_combine(self::COURIERS, array_map(fn ($k) => $names[$k], self::COURIERS)),
            'loginLabel' => self::loginLabel($this->courier),
            'hasSaved' => $this->courier !== 'steadfast' && filled(settings("fraud.{$this->courier}_login")),
            'accounts' => $this->accounts(),
            'sfCount' => SteadfastAccount::query()->count(),
            'steadfastConfigured' => filled(settings('couriers.steadfast_api_key')) && filled(settings('couriers.steadfast_secret_key')),
            'demo' => AppMode::isDemo(),
            'parcels' => $parcels,
            'stats' => $parcels ? $this->parcelStats() : null,
            'parcelCouriers' => $parcels ? array_map(fn ($d) => $d->label(), app(CourierManager::class)->drivers()) : [],
            'parcelStatuses' => ShipmentStatus::cases(),
        ]);
    }
}
