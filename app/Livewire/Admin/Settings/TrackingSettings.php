<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Settings\AppMode;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Tracking\Jobs\SendTrackingEvent;
use App\Domain\Tracking\Models\TrackingEvent;
use App\Domain\Tracking\ServerMode;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts::admin')]
#[Title('Tracking & pixels')]
class TrackingSettings extends Component
{
    use WithPagination;

    /** field => [label, secret?, regex] */
    private const FIELDS = [
        'meta_pixel_id' => ['Meta (Facebook) Pixel ID', false, '/^\d{6,20}$/'],
        'meta_capi_token' => ['Meta Conversions API access token', true, null],
        'meta_test_code' => ['Meta test event code (only while testing)', false, '/^[A-Z0-9]{3,20}$/'],
        'ga4_measurement_id' => ['Google Analytics 4 Measurement ID', false, '/^G-[A-Z0-9]{4,15}$/'],
        'ga4_api_secret' => ['GA4 Measurement Protocol API secret', true, null],
        'gtm_id' => ['Google Tag Manager container ID', false, '/^GTM-[A-Z0-9]{4,10}$/'],
        'gads_conversion_id' => ['Google Ads conversion ID', false, '/^AW-\d{6,15}$/'],
        'gads_purchase_label' => ['Google Ads purchase conversion label', false, '/^[A-Za-z0-9_\-]{4,40}$/'],
        'tiktok_pixel_id' => ['TikTok Pixel ID', false, '/^[A-Z0-9]{10,30}$/'],
        'tiktok_access_token' => ['TikTok Events API access token', true, null],
        'tiktok_test_code' => ['TikTok test event code (only while testing)', false, '/^[A-Z0-9]{3,20}$/'],
        'clarity_id' => ['Microsoft Clarity project ID', false, '/^[a-z0-9]{6,15}$/'],
    ];

    private const PLATFORMS = ['meta', 'ga4', 'gtm', 'gads', 'tiktok', 'clarity'];

    public array $values = [];

    public array $enabled = [];

    public string $purchaseTrigger = 'placed';

    public bool $consentRequired = false;

    /** Meta Conversions API (server-side Purchase) on/off; it also needs the access token. */
    public bool $metaCapi = true;

    /** Meta: also send ViewContent, AddToCart, InitiateCheckout… from the server (same event ids as the pixel). */
    public bool $metaCapiAll = true;

    /** Meta: also send PageView from the server (one call per page; off by default for small servers). */
    public bool $metaCapiPageView = false;

    /** Who sends server-side events: builtin | cloudflare | sgtm | off (App\Domain\Tracking\ServerMode). */
    public string $serverMode = ServerMode::BUILTIN;

    /** Cloudflare Google tag gateway: the path chosen in Cloudflare, e.g. /metrics (empty = Cloudflare changes the scripts itself). */
    public string $gatewayPath = '';

    /** Server GTM container address (Stape or self-hosted), e.g. https://ss.myshop.com */
    public string $sgtmUrl = '';

    /** TikTok: also send view / cart / checkout / search events from the server. */
    public bool $tiktokAll = true;

    public function mount(SettingsRepository $s): void
    {
        $this->authorize(P::ManageTracking->value);
        foreach (self::FIELDS as $key => [$label, $secret]) {
            $this->values[$key] = $secret ? '' : (string) $s->get('tracking.'.$key, '');
        }
        foreach (self::PLATFORMS as $p) {
            $this->enabled[$p] = (bool) $s->get('tracking.'.$p.'_enabled', false);
        }
        $this->purchaseTrigger = (string) $s->get('tracking.purchase_trigger', 'placed');
        $this->consentRequired = (bool) $s->get('tracking.consent_required', false);
        $this->metaCapi = (bool) $s->get('tracking.meta_capi_enabled', true);
        $this->serverMode = ServerMode::current();
        $this->gatewayPath = (string) $s->get('tracking.gateway_path', '');
        $this->sgtmUrl = (string) $s->get('tracking.sgtm_url', '');
        $this->tiktokAll = (bool) $s->get('tracking.tiktok_events_all', true);
        $this->metaCapiAll = (bool) $s->get('tracking.meta_capi_all_events', true);
        $this->metaCapiPageView = (bool) $s->get('tracking.meta_capi_pageview', false);
    }

    public function save(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageTracking->value);
        $rules = ['purchaseTrigger' => ['required', Rule::in(['placed', 'confirmed'])], 'enabled.*' => ['boolean'], 'metaCapi' => ['boolean'], 'metaCapiAll' => ['boolean'], 'metaCapiPageView' => ['boolean'], 'consentRequired' => ['boolean']];
        foreach (self::FIELDS as $key => [$label, $secret, $regex]) {
            $rules['values.'.$key] = $regex ? ['nullable', 'string', 'max:500', 'regex:'.$regex] : ['nullable', 'string', 'max:500'];
        }
        $rules += ['serverMode' => ['required', Rule::in(ServerMode::ALL)], 'tiktokAll' => ['boolean'], 'gatewayPath' => ['nullable', 'string', 'max:60'], 'sgtmUrl' => ['nullable', 'string', 'max:255']];
        $this->values = array_map(fn ($v) => trim((string) $v), $this->values);
        $this->gatewayPath = trim($this->gatewayPath);
        $this->sgtmUrl = trim($this->sgtmUrl);
        // Checked here (not as rules) so the message can say exactly what to type.
        $this->resetErrorBag(['gatewayPath', 'sgtmUrl']);
        if ($this->serverMode === ServerMode::CLOUDFLARE && $this->gatewayPath !== '' && ! ServerMode::cleanPath($this->gatewayPath)) {
            $this->addError('gatewayPath', 'Write one word like /metrics: letters, numbers and dashes only.');

            return;
        }
        if ($this->serverMode === ServerMode::SGTM && ! ServerMode::cleanUrl($this->sgtmUrl)) {
            $this->addError('sgtmUrl', 'Write the address of your server container, like https://ss.myshop.com');

            return;
        }
        $this->validate($rules, ['values.*.regex' => 'This does not look right — copy it exactly from the platform.']);

        foreach (self::FIELDS as $key => [$label, $secret]) {
            $value = $this->values[$key];
            if ($secret && $value === '') {
                continue;
            }
            $s->set('tracking.'.$key, $value === '' ? null : $value, secret: $secret);
            if ($secret) {
                $this->values[$key] = '';
            }
        }
        // Only the known platforms, whatever keys the browser sends.
        foreach (self::PLATFORMS as $p) {
            $s->set('tracking.'.$p.'_enabled', (bool) ($this->enabled[$p] ?? false));
        }
        $s->set('tracking.meta_capi_enabled', $this->metaCapi);
        $s->set('tracking.server_mode', $this->serverMode);
        $s->set('tracking.gateway_path', $this->gatewayPath === '' ? null : ServerMode::cleanPath($this->gatewayPath));
        $s->set('tracking.sgtm_url', $this->sgtmUrl === '' ? null : ServerMode::cleanUrl($this->sgtmUrl));
        $s->set('tracking.tiktok_events_all', $this->tiktokAll);
        $this->gatewayPath = (string) $s->get('tracking.gateway_path', '');
        $this->sgtmUrl = (string) $s->get('tracking.sgtm_url', '');
        $s->set('tracking.meta_capi_all_events', $this->metaCapiAll);
        $s->set('tracking.meta_capi_pageview', $this->metaCapiPageView);
        $s->set('tracking.purchase_trigger', $this->purchaseTrigger);
        $s->set('tracking.consent_required', $this->consentRequired);

        $audit->log('settings.tracking_updated', null, [], ['enabled' => $this->enabled, 'trigger' => $this->purchaseTrigger, 'server_mode' => $this->serverMode]);
        $this->dispatch('hs-toast', message: 'Tracking settings saved.');
    }

    public function resend(int $id): void
    {
        $this->authorize(P::ManageTracking->value);
        $event = TrackingEvent::query()->where('status', 'failed')->findOrFail($id);
        $event->forceFill(['status' => 'pending'])->save();
        SendTrackingEvent::dispatch($event->id);
    }

    public function render(SettingsRepository $s): View
    {
        $meta = [];
        foreach (self::FIELDS as $key => [$label, $secret]) {
            $meta[$key] = ['label' => $label, 'secret' => $secret, 'saved' => filled($s->get('tracking.'.$key))];
        }

        return view('livewire.admin.settings.tracking', [
            'meta' => $meta,
            'events' => TrackingEvent::query()->latest('id')->paginate(10),
            'demo' => AppMode::isDemo(),
        ]);
    }
}
