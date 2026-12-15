<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Fraud\CourierHistoryService;
use App\Domain\Fraud\Models\BlocklistEntry;
use App\Domain\Fraud\RiskDecision;
use App\Domain\Fraud\RiskEngine;
use App\Domain\Fraud\RiskResult;
use App\Domain\Messaging\SmsService;
use App\Domain\Settings\AppMode;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::admin')]
#[Title('Fraud rules')]
class Fraud extends Component
{
    /** Numeric scoring settings (see RiskEngine::defaults()). */
    public array $scores = [];

    public array $bands = [];

    public bool $enabled = true;

    public string $highValue = '';

    /** Block a number once it has this many returned orders (0 = off). */
    public int|string $autoBlockReturns = 0;

    /** The design's on/off switch for auto-block (mirrors autoBlockReturns > 0). */
    public bool $autoBlockOn = false;

    /** No cash on delivery below this delivery success % (0 = off). */
    public int|string $noCodBelow = 0;

    /** What a shopper below that % pays first (a RiskDecision that needs payment). */
    public string $noCodAction = 'advance_delivery';

    // Blocklist form
    public string $blockType = 'phone';

    public string $blockValue = '';

    public string $blockReason = '';

    // Test tool
    public string $testPhone = '';

    public ?array $testResult = null;

    private const SCORE_KEYS = [
        'new_customer_score' => 'New customer (no history)',
        'own_poor_score' => 'Our records: under 50% delivered',
        'own_weak_score' => 'Our records: under 70% delivered',
        'own_good_bonus' => 'Our records: reliable customer (bonus, subtracted)',
        'courier_poor_score' => 'Courier: under 50% delivered',
        'courier_weak_score' => 'Courier: under 70% delivered',
        'courier_good_bonus' => 'Courier: 90%+ delivered (bonus, subtracted)',
        'courier_reports_score' => 'Courier: fraud reports by other merchants',
        'fallback_score' => 'Courier check unavailable + unknown customer',
        'velocity_score' => 'Too many orders in a short time',
        'velocity_phone_orders' => 'Orders from one phone in 24h before it counts',
        'velocity_ip_orders' => 'Orders from one IP in 1h before it counts',
        'high_value_score' => 'High-value order',
        'verified_bonus' => 'Phone verified before (bonus, subtracted)',
    ];

    public function mount(): void
    {
        $this->authorize(P::ManageFraudRules->value);

        foreach (array_keys(self::SCORE_KEYS) as $key) {
            $this->scores[$key] = (int) RiskEngine::setting($key);
        }
        $this->bands = array_values((array) RiskEngine::setting('bands'));
        $this->enabled = (bool) RiskEngine::setting('enabled');
        $this->highValue = Money::toInput((int) RiskEngine::setting('high_value_amount'));
        $this->autoBlockReturns = (int) RiskEngine::setting('auto_block_returns');
        $this->autoBlockOn = (int) $this->autoBlockReturns > 0;
        $this->noCodBelow = (int) RiskEngine::setting('no_cod_below');
        $this->noCodAction = RiskEngine::noCodAction()->value;
    }

    public function addBand(): void
    {
        $this->bands[] = ['min' => 50, 'action' => 'otp'];
    }

    public function removeBand(int $i): void
    {
        unset($this->bands[$i]);
        $this->bands = array_values($this->bands);
    }

    public function save(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorize(P::ManageFraudRules->value);
        $this->validate([
            'scores.*' => ['required', 'integer', 'min:0', 'max:100'],
            'bands' => ['required', 'array', 'min:1', 'max:10'],
            'bands.*.min' => ['required', 'integer', 'min:0', 'max:100', 'distinct'],
            'bands.*.action' => ['required', Rule::enum(RiskDecision::class)],
            'highValue' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'autoBlockReturns' => ['required', 'integer', 'min:0', 'max:50'],
            'noCodBelow' => ['required', 'integer', 'min:0', 'max:100'],
            'noCodAction' => ['required', Rule::in(['advance_delivery', 'partial_payment', 'full_payment'])],
        ], [], ['autoBlockReturns' => 'returned orders', 'noCodBelow' => 'success rate']);
        if (! collect($this->bands)->contains(fn ($b) => (int) $b['min'] === 0)) {
            $this->addError('bands', 'One band must start at 0.');

            return;
        }

        $bands = collect($this->bands)->map(fn ($b) => ['min' => (int) $b['min'], 'action' => $b['action']])->sortBy('min')->values()->all();
        $settings->setMany('fraud', array_merge(array_map('intval', $this->scores), [
            'enabled' => $this->enabled,
            'high_value_amount' => Money::toPoisha($this->highValue),
            'bands' => $bands,
            'auto_block_returns' => (int) $this->autoBlockReturns,
            'no_cod_below' => (int) $this->noCodBelow,
            'no_cod_action' => $this->noCodAction,
        ]));
        $this->bands = $bands;

        $audit->log('settings.fraud_updated', null, [], ['enabled' => $this->enabled, 'bands' => $bands, 'auto_block_returns' => (int) $this->autoBlockReturns, 'no_cod_below' => (int) $this->noCodBelow, 'no_cod_action' => $this->noCodAction]);
        $this->dispatch('hs-toast', message: 'Fraud rules saved.');
    }

    /** Design switch "Block numbers that returned 3+ parcels": on = 3 (or the number already set), off = 0. Saved with the page. */
    public function updatedAutoBlockOn(mixed $on): void
    {
        $this->autoBlockReturns = (bool) $on ? max(3, (int) $this->autoBlockReturns) : 0;
    }

    public function updatedAutoBlockReturns(): void
    {
        $this->autoBlockOn = (int) $this->autoBlockReturns > 0;
    }

    public function testNumber(RiskEngine $engine): void
    {
        $this->authorize(P::ManageFraudRules->value);
        $phone = Phone::normalize($this->testPhone);
        if (! $phone) {
            $this->addError('testPhone', 'Enter a valid mobile number.');

            return;
        }
        /** @var RiskResult $r */
        $r = $engine->assess($phone, 0, null);
        $this->testResult = ['score' => $r->score, 'decision' => $r->decision->label(), 'class' => $r->decision->badgeClass(), 'reasons' => $r->reasons];
    }

    public function addBlock(AuditLogger $audit): void
    {
        $this->authorize(P::ManageFraudRules->value);
        if ($this->blockType === 'phone') {
            $this->blockValue = (string) (Phone::normalize($this->blockValue) ?? $this->blockValue);
        }
        $this->validate([
            'blockType' => ['required', Rule::in(['phone', 'ip'])],
            'blockValue' => ['required', $this->blockType === 'phone' ? 'regex:'.Phone::PATTERN : 'ip', Rule::unique('blocklist_entries', 'value')->where('type', $this->blockType)],
            'blockReason' => ['nullable', 'string', 'max:255'],
        ], ['blockValue.regex' => 'Enter a valid mobile number.']);

        $entry = BlocklistEntry::query()->create(['type' => $this->blockType, 'value' => $this->blockValue, 'reason' => trim($this->blockReason) !== '' ? trim($this->blockReason) : 'Blocked by staff', 'user_id' => auth()->id()]);
        $audit->log('blocklist.added', $entry, [], $entry->only(['type', 'value', 'reason']));
        $this->reset('blockValue', 'blockReason');
    }

    public function removeBlock(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageFraudRules->value);
        $entry = BlocklistEntry::query()->findOrFail($id);
        $audit->log('blocklist.removed', $entry, $entry->only(['type', 'value', 'reason']));
        $entry->delete();
    }

    public function render(): View
    {
        return view('livewire.admin.settings.fraud', [
            'labels' => self::SCORE_KEYS,
            'actions' => RiskDecision::cases(),
            'blocklist' => BlocklistEntry::query()->latest('id')->limit(100)->get(),
            'onlinePayment' => RiskEngine::onlinePaymentAvailable(),
            'smsAvailable' => app(SmsService::class)->isAvailable(),
            'courierSources' => array_map(fn ($p) => CourierHistoryService::NAMES[$p->key()] ?? $p->key(), app(CourierHistoryService::class)->providers()),
            'demo' => AppMode::isDemo(),
        ]);
    }
}
