<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Payments\Gateways\BkashGateway;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\PaymentBadges;
use App\Domain\Payments\PaymentManager;
use App\Domain\Settings\AppMode;
use App\Domain\Settings\SettingsRepository;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Payment methods and gateway credentials (secrets encrypted, never shown again). */
#[Layout('layouts::admin')]
#[Title('Payments')]
class Payments extends Component
{
    /** gateway => [field => [label, secret?]] */
    private const FIELDS = [
        'bkash' => [
            'bkash_base_url' => ['API base URL (bKash gives you the live URL)', false],
            'bkash_username' => ['Username', false],
            'bkash_password' => ['Password', true],
            'bkash_app_key' => ['App key', true],
            'bkash_app_secret' => ['App secret', true],
        ],
        'sslcommerz' => [
            'sslcommerz_store_id' => ['Store ID', false],
            'sslcommerz_store_password' => ['Store password', true],
        ],
        'aamarpay' => [
            'aamarpay_store_id' => ['Store ID', false],
            'aamarpay_signature_key' => ['Signature key', true],
        ],
    ];

    public array $values = [];

    public array $enabled = [];

    public bool $codEnabled = true;

    public bool $sslSandbox = true;

    public bool $aamarSandbox = true;

    public string $manualLabel = '';

    public string $manualAccounts = '';

    public int $unpaidCancelHours = 24;

    /** Result of "Test connection" for bKash: ['ok' => bool, 'message' => string]. */
    public ?array $bkashTest = null;

    /** "Pay With" marks shown in the footer (keys of PaymentBadges::ALL). */
    public array $badges = [];

    public function mount(SettingsRepository $s): void
    {
        $this->authorize(P::ManagePaymentGateways->value);
        foreach (self::FIELDS as $fields) {
            foreach ($fields as $key => [$label, $secret]) {
                $this->values[$key] = $secret ? '' : (string) $s->get('payments.'.$key, $key === 'bkash_base_url' ? BkashGateway::SANDBOX : '');
            }
        }
        foreach (['mock', 'bkash', 'sslcommerz', 'aamarpay', 'manual'] as $g) {
            $this->enabled[$g] = (bool) $s->get('payments.'.$g.'_enabled', $g === 'mock');
        }
        $this->codEnabled = (bool) $s->get('payments.cod_enabled', true);
        $this->sslSandbox = (bool) $s->get('payments.sslcommerz_sandbox', true);
        $this->aamarSandbox = (bool) $s->get('payments.aamarpay_sandbox', true);
        $this->manualLabel = (string) $s->get('payments.manual_label', 'bKash / Nagad Send Money');
        $this->manualAccounts = (string) $s->get('payments.manual_accounts', '');
        $this->unpaidCancelHours = (int) $s->get('payments.unpaid_cancel_hours', 24);
        $this->badges = app(PaymentBadges::class)->shown();
    }

    public function save(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManagePaymentGateways->value);
        $this->validate([
            'values.*' => ['nullable', 'string', 'max:255'],
            // bKash credentials are sent to this address, so it must be one of bKash's own servers.
            'values.bkash_base_url' => ['nullable', 'url:https', 'regex:~^https://[a-z0-9.-]+\.(bka\.sh|bkash\.com)(/[A-Za-z0-9._/-]*)?$~i'],
            'enabled.*' => ['boolean'],
            'manualLabel' => ['required', 'string', 'max:60'],
            'manualAccounts' => [$this->enabled['manual'] ?? false ? 'required' : 'nullable', 'string', 'max:1000'],
            'unpaidCancelHours' => ['required', 'integer', 'min:1', 'max:168'],
            'badges' => ['array'],
            'badges.*' => ['string', 'in:'.implode(',', array_keys(PaymentBadges::ALL))],
        ], ['manualAccounts.required' => 'Write the numbers customers should send money to.', 'values.bkash_base_url.regex' => 'Use the address bKash gave you (it ends in bka.sh or bkash.com).']);

        if (! $this->codEnabled && ! array_filter($this->enabled)) {
            $this->addError('codEnabled', 'Keep at least one payment method switched on.');

            return;
        }

        foreach (self::FIELDS as $fields) {
            foreach ($fields as $key => [$label, $secret]) {
                $value = trim((string) ($this->values[$key] ?? ''));
                if ($s->isOverriddenByEnv('payments.'.$key) || ($secret && $value === '')) {
                    continue;
                }
                $s->set('payments.'.$key, $value === '' ? null : $value, secret: $secret);
                if ($secret) {
                    $this->values[$key] = '';
                }
            }
        }
        foreach ($this->enabled as $g => $on) {
            if ($g === 'mock' && ! AppMode::isDemo()) {
                continue;
            }
            $s->set('payments.'.$g.'_enabled', (bool) $on);
        }
        $s->setMany('payments', [
            'cod_enabled' => $this->codEnabled,
            'sslcommerz_sandbox' => $this->sslSandbox,
            'aamarpay_sandbox' => $this->aamarSandbox,
            'manual_label' => trim($this->manualLabel),
            'manual_accounts' => trim($this->manualAccounts) ?: null,
            'unpaid_cancel_hours' => $this->unpaidCancelHours,
        ]);
        $s->set(PaymentBadges::SETTING, $this->badges = PaymentBadges::clean($this->badges));

        $audit->log('settings.payments_updated', null, [], ['enabled' => $this->enabled, 'cod' => $this->codEnabled]);
        $this->dispatch('hs-toast', message: 'Payment settings saved.');
    }

    /** Fill bKash's public sandbox test account (test money only) into the bKash boxes. Saved with the page. */
    public function useBkashSandbox(): void
    {
        $this->authorize(P::ManagePaymentGateways->value);
        $this->values['bkash_base_url'] = BkashGateway::SANDBOX;
        foreach (BkashGateway::SANDBOX_TEST_KEYS as $field => $value) {
            $this->values['bkash_'.$field] = $value;
        }
        $this->enabled['bkash'] = true;
        $this->dispatch('hs-toast', message: 'bKash sandbox test keys filled in. Press Save, then Test connection.');
    }

    /** Log in to bKash with the SAVED details and say whether it worked. */
    public function testBkash(): void
    {
        $this->authorize(P::ManagePaymentGateways->value);
        $gateway = app(PaymentManager::class)->driver('bkash');
        if (! $gateway instanceof BkashGateway || ! $gateway->isConfigured()) {
            $this->bkashTest = ['ok' => false, 'message' => 'Fill in all bKash boxes and press Save first.'];

            return;
        }
        try {
            $gateway->testConnection();
            $this->bkashTest = ['ok' => true, 'message' => 'Connected to bKash'.($gateway->isSandbox() ? ' sandbox (test money only).' : ' (live).')];
        } catch (PaymentException $e) {
            $this->bkashTest = ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /** Tick the marks that match the payment methods switched on above (after saving). */
    public function matchBadgesToMethods(): void
    {
        $this->authorize(P::ManagePaymentGateways->value);
        $this->badges = app(PaymentBadges::class)->fromEnabledMethods();
    }

    public function render(): View
    {
        $s = app(SettingsRepository::class);
        $saved = [];
        foreach (self::FIELDS as $fields) {
            foreach ($fields as $key => [$label, $secret]) {
                $saved[$key] = ['label' => $label, 'secret' => $secret, 'saved' => filled($s->get('payments.'.$key)), 'env' => $s->isOverriddenByEnv('payments.'.$key)];
            }
        }

        return view('livewire.admin.settings.payments', [
            'groups' => self::FIELDS,
            'meta' => $saved,
            'drivers' => app(PaymentManager::class)->drivers(),
            'demo' => AppMode::isDemo(),
            'allBadges' => PaymentBadges::ALL,
            'ipnUrl' => route('webhooks.payment.ipn', 'sslcommerz'),
        ]);
    }
}
