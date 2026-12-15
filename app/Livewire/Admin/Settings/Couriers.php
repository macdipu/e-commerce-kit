<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Shipping\CourierManager;
use App\Domain\Shipping\Couriers\CarrybeeCourier;
use App\Domain\Shipping\Couriers\CourierException;
use App\Domain\Shipping\Couriers\PathaoCourier;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

/**
 * Courier credentials. Secrets are stored encrypted and never sent back to
 * the browser: the form shows "saved" and leaves the field empty; typing a
 * new value replaces it. Values set in .env win and cannot be edited here.
 */
#[Layout('layouts::admin')]
#[Title('Couriers')]
class Couriers extends Component
{
    /** key => [label, secret?] */
    private const FIELDS = [
        'steadfast_api_key' => ['Steadfast API key', true],
        'steadfast_secret_key' => ['Steadfast secret key', true],
        'steadfast_webhook_token' => ['Steadfast webhook bearer token (you choose it)', true],
        'pathao_client_id' => ['Pathao client ID', false],
        'pathao_client_secret' => ['Pathao client secret', true],
        'pathao_username' => ['Pathao merchant email', false],
        'pathao_password' => ['Pathao merchant password', true],
        'pathao_store_id' => ['Pathao store ID', false],
        'pathao_webhook_secret' => ['Pathao webhook secret', true],
        'carrybee_client_id' => ['Carrybee Client ID', false],
        'carrybee_client_secret' => ['Carrybee Client Secret', true],
        'carrybee_client_context' => ['Carrybee Client Context', true],
        'carrybee_store_id' => ['Carrybee store ID', false],
        'carrybee_webhook_secret' => ['Carrybee webhook secret (from its Webhook Integration page)', true],
    ];

    private const COURIERS = ['steadfast', 'pathao', 'carrybee'];

    public array $values = [];

    public bool $pathaoSandbox = false;

    public bool $carrybeeSandbox = false;

    public string $default = '';

    /** courier => used for booking (off = hidden from the booking list; tracking of sent parcels continues). */
    public array $enabled = [];

    public array $testResults = [];

    /** Pickup stores found by "Test connection", per courier, to choose from (server-set only). */
    #[Locked]
    public array $stores = [];

    public function mount(SettingsRepository $settings): void
    {
        $this->authorize(P::ManageCourierIntegrations->value);
        foreach (self::FIELDS as $key => [$label, $secret]) {
            $this->values[$key] = $secret ? '' : (string) $settings->get('couriers.'.$key, '');
        }
        $this->pathaoSandbox = (bool) $settings->get('couriers.pathao_sandbox', false);
        $this->carrybeeSandbox = (bool) $settings->get('couriers.carrybee_sandbox', false);
        $this->default = (string) $settings->get('couriers.default', '');
        foreach (self::COURIERS as $courier) {
            $this->enabled[$courier] = (bool) $settings->get('couriers.'.$courier.'_enabled', true);
        }
    }

    public function save(SettingsRepository $settings, AuditLogger $audit, CourierManager $couriers): void
    {
        $this->authorize(P::ManageCourierIntegrations->value);
        $this->validate([
            'values.*' => ['nullable', 'string', 'max:255'],
            'values.pathao_store_id' => ['nullable', 'integer'],
            'default' => ['nullable', Rule::in(array_keys($couriers->drivers()))],
            'enabled' => ['array'],
            'enabled.*' => ['boolean'],
        ]);

        $changed = [];
        foreach (self::FIELDS as $key => [$label, $secret]) {
            $value = trim((string) ($this->values[$key] ?? ''));
            if ($settings->isOverriddenByEnv('couriers.'.$key)) {
                continue;
            }
            if ($secret && $value === '') {
                continue; // keep the saved secret
            }
            $settings->set('couriers.'.$key, $value === '' ? null : $value, secret: $secret);
            $changed[] = $key;
        }
        $settings->set('couriers.pathao_sandbox', $this->pathaoSandbox);
        $settings->set('couriers.carrybee_sandbox', $this->carrybeeSandbox);
        $settings->set('couriers.default', $this->default ?: null);
        // Only the known couriers, whatever else the browser sends.
        foreach (self::COURIERS as $courier) {
            $settings->set('couriers.'.$courier.'_enabled', (bool) ($this->enabled[$courier] ?? true));
        }

        foreach (self::FIELDS as $key => [$label, $secret]) {
            if ($secret) {
                $this->values[$key] = '';
            }
        }
        $audit->log('settings.couriers_updated', null, [], ['fields_changed' => $changed]);
        $this->dispatch('hs-toast', message: 'Courier settings saved.');
    }

    public function test(string $courier, CourierManager $couriers, SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorize(P::ManageCourierIntegrations->value);
        try {
            $driver = $couriers->driver($courier);
            $this->testResults[$courier] = ['ok' => true, 'message' => $driver->testConnection()];
            if ($driver instanceof PathaoCourier || $driver instanceof CarrybeeCourier) {
                $this->stores[$courier] = $driver->stores();
                $active = array_values(array_filter($this->stores[$courier], fn ($s) => $s['active']));
                // One store and none chosen yet: use it, so the owner does not have to look up its ID.
                if (blank($settings->get('couriers.'.$courier.'_store_id')) && count($active) === 1) {
                    $this->useStore($courier, (string) $active[0]['id'], $settings, $audit);
                }
            }
        } catch (CourierException $e) {
            $this->testResults[$courier] = ['ok' => false, 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            $this->testResults[$courier] = ['ok' => false, 'message' => 'Unexpected error: '.class_basename($e)];
        }
    }

    /** Pick the pickup store from the list "Test connection" found. */
    public function useStore(string $courier, string $storeId, SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorize(P::ManageCourierIntegrations->value);
        $store = collect($this->stores[$courier] ?? [])->first(fn ($s) => (string) $s['id'] === $storeId);
        $key = $courier.'_store_id';
        if (! $store || ! isset(self::FIELDS[$key]) || $settings->isOverriddenByEnv('couriers.'.$key)) {
            return;
        }
        $settings->set('couriers.'.$key, $storeId);
        $this->values[$key] = $storeId;
        $audit->log('settings.couriers_updated', null, [], ['fields_changed' => [$key]]);
        $this->dispatch('hs-toast', message: ucfirst($courier).' will collect parcels from “'.$store['name'].'”.');
    }

    public function render(): View
    {
        $settings = app(SettingsRepository::class);
        $couriers = app(CourierManager::class);
        $status = [];
        foreach (self::FIELDS as $key => [$label, $secret]) {
            $status[$key] = [
                'label' => $label,
                'secret' => $secret,
                'saved' => filled($settings->get('couriers.'.$key)),
                'env' => $settings->isOverriddenByEnv('couriers.'.$key),
            ];
        }

        return view('livewire.admin.settings.couriers', [
            'fields' => $status,
            'drivers' => $couriers->drivers(),
            'webhookUrls' => [
                'steadfast' => route('webhooks.courier', ['courier' => 'steadfast', 'token' => $couriers->webhookToken('steadfast')]),
                'pathao' => route('webhooks.courier', ['courier' => 'pathao', 'token' => $couriers->webhookToken('pathao')]),
                'carrybee' => route('webhooks.courier', ['courier' => 'carrybee', 'token' => $couriers->webhookToken('carrybee')]),
            ],
        ]);
    }
}
