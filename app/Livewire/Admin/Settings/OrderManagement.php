<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\OrderSync\Drivers\EcomDrive;
use App\Domain\OrderSync\Models\OrderSyncRecord;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Support\CanonicalUrl;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

/**
 * Connect the shop to EcomDrive (an order management system) — or leave it again.
 * Connecting: paste the business ID and API key, press Connect (the connection is tested
 * first), then paste our webhook address into EcomDrive. Leaving: one button; orders unlock.
 */
#[Layout('layouts::admin')]
#[Title('EcomDrive (order management)')]
class OrderManagement extends Component
{
    public bool $enabled = false;

    public string $provider = 'ecomdrive';

    public string $businessId = '';

    /** Never filled from the database; empty = keep the saved key. */
    public string $apiKey = '';

    /** Never filled from the database; empty = keep the saved secret. */
    public string $webhookSecret = '';

    public bool $sendIncomplete = true;

    public int $existingDays = 7;

    public ?string $result = null;

    public bool $resultOk = false;

    public function mount(SettingsRepository $s, OrderSync $sync): void
    {
        $this->authorize(P::ManageOrderSync->value);
        $this->enabled = $sync->enabled();
        $this->provider = $sync->provider() ?? 'ecomdrive';
        $this->businessId = (string) $s->get('ecomdrive.business_id', '');
        $this->sendIncomplete = (bool) $s->get('order_sync.send_incomplete', true);
    }

    /** Providers staff may pick: the demo one only outside a live shop. */
    private function providers(): array
    {
        return app()->isProduction() && config('hellosquare.mode') !== 'demo'
            ? ['ecomdrive' => OrderSync::PROVIDERS['ecomdrive']]
            : OrderSync::PROVIDERS;
    }

    /** Save the details. Switching on tests the connection first and stays off if it fails. */
    public function save(SettingsRepository $s, OrderSync $sync, AuditLogger $audit): void
    {
        $this->authorize(P::ManageOrderSync->value);
        $this->apiKey = trim($this->apiKey);
        $this->webhookSecret = trim($this->webhookSecret);
        $this->businessId = trim($this->businessId);
        $this->validate([
            'provider' => ['required', 'in:'.implode(',', array_keys($this->providers()))],
            'businessId' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'apiKey' => ['nullable', 'string', function ($attr, $value, $fail) {
                if ($value !== '' && ! EcomDrive::validApiKey($value)) {
                    $fail('That does not look like an EcomDrive API key (it starts with ecd_ or ecds_ followed by 64 letters and numbers).');
                }
            }],
            'webhookSecret' => ['nullable', 'string', 'min:16', 'max:200', 'regex:/^\S+$/'],
        ], [
            'businessId.regex' => 'Copy the business ID exactly as EcomDrive shows it.',
            'webhookSecret.min' => 'Copy the whole signing secret from EcomDrive (it starts with ecdw_).',
            'webhookSecret.regex' => 'The signing secret has no spaces: copy it again from EcomDrive.',
        ]);

        $wasEnabled = $sync->enabled();
        $s->set('order_sync.provider', $this->provider);
        $s->set('ecomdrive.business_id', $this->businessId !== '' ? $this->businessId : null);
        if ($this->apiKey !== '') {
            $s->set('ecomdrive.api_key', $this->apiKey, secret: true);
        }
        if ($this->webhookSecret !== '') {
            $s->set('ecomdrive.webhook_secret', $this->webhookSecret, secret: true);
        }
        $this->reset('apiKey', 'webhookSecret');
        $s->set('order_sync.send_incomplete', $this->sendIncomplete);

        if ($this->enabled && ! $wasEnabled) {
            // Connect only if the details really work, so no order is sent to a broken connection.
            try {
                $driver = $sync->driver($this->provider);
                $message = $driver?->testConnection() ?? throw new \RuntimeException('Choose an order management system.');
            } catch (Throwable $e) {
                $this->enabled = false;
                $s->set('order_sync.enabled', false);
                [$this->resultOk, $this->result] = [false, 'Not connected: '.$e->getMessage()];

                return;
            }
            $s->set('order_sync.enabled', true);
            $audit->log('settings.order_sync_connected', null, [], ['provider' => $this->provider]);
            [$this->resultOk, $this->result] = [true, $message.' New orders now go to '.$driver->label().'.'];

            return;
        }

        $s->set('order_sync.enabled', $this->enabled);
        if ($wasEnabled && ! $this->enabled) {
            $audit->log('settings.order_sync_paused', null, [], ['provider' => $this->provider]);
            [$this->resultOk, $this->result] = [true, 'Paused. New orders stay in HelloSquare and every order can be changed here again. Your keys are kept.'];

            return;
        }
        $audit->log('settings.order_sync_updated', null, [], ['provider' => $this->provider, 'enabled' => $this->enabled, 'send_incomplete' => $this->sendIncomplete]);
        [$this->resultOk, $this->result] = [true, 'Saved.'];
    }

    public function test(OrderSync $sync): void
    {
        $this->authorize(P::ManageOrderSync->value);
        try {
            $message = $sync->driver($this->provider)?->testConnection() ?? 'Choose an order management system.';
            [$this->resultOk, $this->result] = [true, $message];
        } catch (Throwable $e) {
            [$this->resultOk, $this->result] = [false, $e->getMessage()];
        }
    }

    /** Joining with orders already in the shop: send the open ones not yet with a courier. */
    public function sendExisting(OrderSync $sync, AuditLogger $audit): void
    {
        $this->authorize(P::ManageOrderSync->value);
        $this->validate(['existingDays' => ['required', 'integer', 'min:1', 'max:30']]);
        if (! $sync->active()) {
            [$this->resultOk, $this->result] = [false, 'Connect first, then send your open orders.'];

            return;
        }
        $count = $sync->queueExisting($this->existingDays);
        $audit->log('settings.order_sync_sent_existing', null, [], ['days' => $this->existingDays, 'orders' => $count]);
        [$this->resultOk, $this->result] = [true, $count ? "{$count} open order(s) are being sent. They appear in EcomDrive in a minute or two." : 'No open orders to send.'];
    }

    /** Leaving: switch off and erase the keys. Orders unlock and stay as they are. */
    public function disconnect(OrderSync $sync, AuditLogger $audit): void
    {
        $this->authorize(P::ManageOrderSync->value);
        $stopped = $sync->disconnect();
        $audit->log('settings.order_sync_disconnected', null, [], ['provider' => $this->provider, 'unsent' => $stopped]);
        $this->enabled = false;
        $this->reset('apiKey', 'webhookSecret');
        [$this->resultOk, $this->result] = [true, 'Disconnected and keys erased. All orders can be run in HelloSquare again; they keep their last status.'
            .' Also delete the webhook in EcomDrive (Settings → Integrations → Order webhooks).'];
    }

    public function retry(int $recordId, OrderSync $sync): void
    {
        $this->authorize(P::ManageOrderSync->value);
        $record = OrderSyncRecord::query()->findOrFail($recordId);
        if (! $record->canRetry()) {
            return;
        }
        $sync->retry($record);
        [$this->resultOk, $this->result] = [true, 'Sending again.'];
    }

    public function render(SettingsRepository $s, OrderSync $sync): View
    {
        $recent = OrderSyncRecord::query()->latest('id')->limit(10)->get();
        $counts = OrderSyncRecord::query()->where('subject_type', OrderSyncRecord::ORDER)
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all();

        return view('livewire.admin.settings.order-management', [
            'providers' => $this->providers(),
            'keySaved' => filled($s->get('ecomdrive.api_key')),
            'secretSaved' => filled($s->get('ecomdrive.webhook_secret')),
            'connected' => $sync->active(),
            'webhookUrl' => CanonicalUrl::during(fn () => route('webhooks.order-sync', ['provider' => $this->provider])),
            'recent' => $recent,
            'counts' => $counts,
            'hasHistory' => $recent->isNotEmpty(),
        ]);
    }
}
