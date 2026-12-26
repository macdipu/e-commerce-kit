<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Settings\ServerHelper;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Settings\SiteSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

/** Shop address (domain), admin panel address and storefront language: no .env editing needed. */
#[Layout('layouts::admin')]
#[Title('Website & domain')]
class Website extends Component
{
    public string $url = '';

    public string $adminPath = '';

    public string $locale = 'en';

    /** Save the address even if the check cannot reach it yet. */
    public bool $force = false;

    public ?string $checkResult = null;

    /** "Connect your own domain" (servers set up with the installer: the root helper does the work). */
    public string $newDomain = '';

    public bool $connecting = false;

    public ?string $connectError = null;

    public bool $checkOk = false;

    /** Search engines: home page title + description, and whether the shop may be indexed. */
    public string $seoTitle = '';

    public string $seoDescription = '';

    public bool $allowIndexing = true;

    /** AI: may training crawlers read the shop, may AI agents use the ordering API, and may they place orders. */
    public bool $allowAiTraining = true;

    public bool $agentsEnabled = true;

    public bool $agentOrders = true;

    /** May a customer mobile app use the shop's REST API (/api/v1)? */
    public bool $customerApi = false;

    /** Off = visitors see a "Coming soon" page (signed-in staff still see the shop). */
    public bool $shopOpen = true;

    public string $closedMessage = '';

    public function mount(SettingsRepository $s): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->url = (string) config('app.url');
        $this->adminPath = (string) config('ecom.admin_path');
        $this->locale = (string) config('app.locale');
        $this->seoTitle = (string) $s->get('seo.home_title', '');
        $this->seoDescription = (string) $s->get('seo.home_description', '');
        $this->allowIndexing = (bool) $s->get('seo.allow_indexing', true);
        $this->allowAiTraining = (bool) $s->get('seo.allow_ai_training', true);
        $this->agentsEnabled = (bool) $s->get('agents.enabled', true);
        $this->agentOrders = (bool) $s->get('agents.orders_enabled', true);
        $this->customerApi = (bool) $s->get('customer_api.enabled', false);
        $this->shopOpen = (bool) $s->get('shop.open', true);
        $this->closedMessage = (string) $s->get('shop.closed_message', '');
    }

    public function check(): void
    {
        $this->authorize(P::ManageSettings->value);
        $url = SiteSettings::normaliseUrl($this->url);
        if (! $url) {
            $this->addError('url', 'Write a web address like myshop.com or https://myshop.com.');

            return;
        }
        $this->url = $url;
        [$this->checkOk, $this->checkResult] = $this->reaches($url);
    }

    public function save(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->adminPath = strtolower(trim($this->adminPath, " /\t"));
        $this->validate([
            'url' => ['required', 'string', 'max:200'],
            'adminPath' => ['required', 'string', function ($attr, $value, $fail) {
                if (! SiteSettings::validAdminPath($value)) {
                    $fail('Use 3–40 lowercase letters, numbers or dashes, and not a word the shop already uses (like "cart" or "products").');
                }
            }],
            'locale' => ['required', Rule::in(array_keys(SiteSettings::LOCALES))],
            'seoTitle' => ['nullable', 'string', 'max:70'],
            'seoDescription' => ['nullable', 'string', 'max:160'],
            'allowIndexing' => ['boolean'],
            'allowAiTraining' => ['boolean'],
            'agentsEnabled' => ['boolean'],
            'agentOrders' => ['boolean'],
            'customerApi' => ['boolean'],
            'shopOpen' => ['boolean'],
            'closedMessage' => ['nullable', 'string', 'max:200'],
        ], [
            'seoTitle.max' => 'Search engines show about 60 characters; keep the title under 70.',
            'seoDescription.max' => 'Search engines show about 155 characters; keep it under 160.',
        ]);

        $url = SiteSettings::normaliseUrl($this->url);
        if (! $url) {
            $this->addError('url', 'Write a web address like myshop.com or https://myshop.com.');

            return;
        }
        $this->url = $url;

        $old = ['url' => config('app.url'), 'admin_path' => config('ecom.admin_path'), 'locale' => config('app.locale')];
        $old += ['allow_indexing' => (bool) $s->get('seo.allow_indexing', true), 'shop_open' => (bool) $s->get('shop.open', true)];
        if ($url !== rtrim((string) $old['url'], '/') && ! $this->force) {
            [$this->checkOk, $this->checkResult] = $this->reaches($url);
            if (! $this->checkOk) {
                $this->addError('url', 'This address does not reach this shop yet. Fix the domain first, or tick "Save anyway".');

                return;
            }
        }

        $s->setMany('site', ['url' => $url, 'admin_path' => $this->adminPath, 'locale' => $this->locale]);
        $s->setMany('seo', ['home_title' => trim($this->seoTitle), 'home_description' => trim($this->seoDescription), 'allow_indexing' => $this->allowIndexing, 'allow_ai_training' => $this->allowAiTraining]);
        $s->setMany('agents', ['enabled' => $this->agentsEnabled, 'orders_enabled' => $this->agentOrders]);
        $s->set('customer_api.enabled', $this->customerApi);
        Cache::forget('seo.llms');
        $s->setMany('shop', ['open' => $this->shopOpen, 'closed_message' => trim($this->closedMessage)]);
        $audit->log('settings.website_updated', null, $old, ['url' => $url, 'admin_path' => $this->adminPath, 'locale' => $this->locale, 'allow_indexing' => $this->allowIndexing, 'shop_open' => $this->shopOpen, 'ai_training' => $this->allowAiTraining, 'agents' => $this->agentsEnabled, 'agent_orders' => $this->agentOrders, 'customer_api' => $this->customerApi]);

        if ($this->adminPath !== $old['admin_path']) {
            if (app()->routesAreCached()) {
                Artisan::call('route:cache');
            }
            session()->flash('status', 'Saved. The admin panel now lives at /'.$this->adminPath.' — bookmark it.');
            $this->redirect('/'.$this->adminPath.'/settings/website');

            return;
        }

        session()->flash('status', 'Website settings saved.');
        $this->redirect(admin_path('settings/website'));
    }

    public function connect(AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->connectError = null;
        if (! ServerHelper::available()) {
            $this->connectError = 'This server cannot connect domains by itself. Point the domain in your hosting panel, then save the shop address above.';

            return;
        }
        $domain = ServerHelper::domainFrom($this->newDomain);
        if (! $domain) {
            $this->addError('newDomain', 'Write just the domain, like myshop.com.');

            return;
        }
        if ($domain === parse_url((string) config('app.url'), PHP_URL_HOST)) {
            $this->addError('newDomain', 'The shop already uses this address.');

            return;
        }
        if (ServerHelper::busy()) {
            $this->addError('newDomain', 'The server is still working on the last change. Please wait a minute.');

            return;
        }
        $this->newDomain = $domain;
        ServerHelper::request($domain);
        $this->connecting = true;
        $audit->log('settings.domain_connect_requested', null, [], ['domain' => $domain]);
    }

    /** Called every few seconds while connecting. */
    public function poll(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        if (! $this->connecting) {
            return;
        }
        $result = ServerHelper::result();
        if (! $result || $result['domain'] !== $this->newDomain || $result['status'] === 'working') {
            return;
        }
        $this->connecting = false;
        ServerHelper::clearResult();
        if ($result['status'] !== 'ok') {
            $this->connectError = $result['message'] ?: 'The domain could not be connected.';

            return;
        }
        // Build the address ourselves (only the scheme comes from the helper's answer).
        $url = (str_starts_with($result['message'], 'https://') ? 'https://' : 'http://').$this->newDomain;
        $old = (string) config('app.url');
        $s->set('site.url', $url);
        $audit->log('settings.domain_connected', null, ['url' => $old], ['url' => $url]);
        session()->flash('status', 'Your shop now opens at '.$url.'. Sign in again on the new address if asked.');
        $this->redirect($url.'/'.config('ecom.admin_path').'/settings/website');
    }

    /** @return array{0: bool, 1: string} */
    private function reaches(string $url): array
    {
        try {
            $response = Http::timeout(8)->connectTimeout(5)->acceptJson()->get($url.'/.well-known/ecom');
        } catch (Throwable $e) {
            return [false, str_starts_with($url, 'https://')
                ? 'Could not open '.$url.'. The domain may not point to this server yet, or HTTPS is not set up for it.'
                : 'Could not open '.$url.'. The domain may not point to this server yet.'];
        }
        if ($response->successful() && $response->json('id') === SiteSettings::installationId()) {
            return [true, $url.' reaches this shop.'];
        }
        if ($response->successful() && $response->json('app') === 'ecom') {
            return [false, $url.' shows a different E-Commerce Kit shop.'];
        }

        return [false, $url.' answered, but it is not this shop (HTTP '.$response->status().'). Point the domain to this server.'];
    }

    public function render(): View
    {
        return view('livewire.admin.settings.website', [
            'locales' => SiteSettings::LOCALES,
            'host' => request()->getSchemeAndHttpHost(),
            'helper' => ServerHelper::available(),
            'serverIp' => ServerHelper::ip(),
        ]);
    }
}
