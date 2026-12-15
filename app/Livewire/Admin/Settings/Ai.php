<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Recommendations\Ai\AnthropicProvider;
use App\Domain\Recommendations\Ai\PromptBuilder;
use App\Domain\Recommendations\Ai\ProviderManager;
use App\Domain\Recommendations\ShoppingAssistant;
use App\Domain\Settings\AppMode;
use App\Domain\Settings\SettingsRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::admin')]
#[Title('AI assistant')]
class Ai extends Component
{
    public string $provider = 'none';

    public string $apiKey = '';

    public string $model = '';

    public string $baseUrl = '';

    public int $monthlyLimit = 500;

    public string $tone = 'friendly';

    /** Owner's extra notes added to the assistant's instructions. */
    public string $instructions = '';

    /** Questions one customer (internet connection) may ask per day; 0 = no daily limit. */
    public int|string $dailyLimit = 20;

    public bool $whatsappHandover = true;

    /** Show the assistant on the shop (off hides it without losing the provider set-up). */
    public bool $showOnShop = true;

    public string $testQuestion = 'Something healthy for breakfast';

    public ?string $testResult = null;

    public function mount(SettingsRepository $s): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->provider = (string) $s->get('ai.provider', 'none');
        $this->model = (string) $s->get('ai.model', '');
        $this->baseUrl = (string) $s->get('ai.base_url', '');
        $this->monthlyLimit = (int) $s->get('ai.monthly_limit', 500);
        $this->tone = (string) $s->get('ai.tone', 'friendly');
        $this->instructions = (string) $s->get('ai.instructions', '');
        $this->dailyLimit = (int) $s->get('ai.daily_limit_per_customer', 20);
        $this->whatsappHandover = (bool) $s->get('ai.whatsapp_handover', true);
        $this->showOnShop = (bool) $s->get('ai.show_on_shop', true);
    }

    public function save(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->validate([
            'provider' => ['required', Rule::in(array_keys(ProviderManager::PROVIDERS))],
            'apiKey' => ['nullable', 'string', 'max:300'],
            'model' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:\/\-]+$/', Rule::requiredIf($this->provider === 'openai_compatible')],
            'baseUrl' => ['nullable', 'url:https,http', 'max:255', Rule::requiredIf($this->provider === 'openai_compatible')],
            'monthlyLimit' => ['integer', 'min:0', 'max:1000000'],
            'tone' => ['required', Rule::in(array_keys(PromptBuilder::TONES))],
            'instructions' => ['nullable', 'string', 'max:500'],
            'dailyLimit' => ['required', 'integer', 'min:0', 'max:500'],
            'whatsappHandover' => ['boolean'],
            'showOnShop' => ['boolean'],
        ], [], ['dailyLimit' => 'messages per customer per day']);
        if ($this->provider === 'mock' && AppMode::isProduction()) {
            $this->addError('provider', 'The demo assistant only works in demo mode.');

            return;
        }

        // A saved key is only ever sent to the service it was saved for. If the
        // provider or its address changes, the key must be typed again.
        $moved = $this->provider !== (string) $s->get('ai.provider', 'none')
            || (trim($this->baseUrl) ?: null) !== ($s->get('ai.base_url') ?: null);
        if ($moved && trim($this->apiKey) === '' && filled($s->get('ai.api_key'))) {
            $s->set('ai.api_key', null, secret: true);
            $keyRemoved = true;
        }

        $s->set('ai.provider', $this->provider);
        $s->set('ai.model', trim($this->model) ?: null);
        $s->set('ai.base_url', trim($this->baseUrl) ?: null);
        $s->set('ai.monthly_limit', $this->monthlyLimit);
        $s->setMany('ai', [
            'tone' => $this->tone,
            'instructions' => trim($this->instructions) ?: null,
            'daily_limit_per_customer' => (int) $this->dailyLimit,
            'whatsapp_handover' => $this->whatsappHandover,
            'show_on_shop' => $this->showOnShop,
        ]);
        if (trim($this->apiKey) !== '') {
            $s->set('ai.api_key', trim($this->apiKey), secret: true);
            $this->apiKey = '';
        }
        $audit->log('settings.ai_updated', null, [], ['provider' => $this->provider, 'model' => $this->model, 'monthly_limit' => $this->monthlyLimit, 'tone' => $this->tone, 'daily_limit' => (int) $this->dailyLimit]);
        $this->dispatch('hs-toast', error: ! empty($keyRemoved), message: empty($keyRemoved)
            ? 'AI settings saved.'
            : 'AI settings saved. The provider or its address changed, so the saved API key was removed: enter the key for the new provider.');
    }

    public function removeKey(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $s->set('ai.api_key', null, secret: true);
        $audit->log('settings.ai_key_removed');
    }

    public function test(ShoppingAssistant $assistant): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->validate(['testQuestion' => ['required', 'string', 'max:300']]);
        Cache::forget(ShoppingAssistant::cacheKey($this->testQuestion));
        $result = $assistant->ask($this->testQuestion);
        $names = $result['products']->pluck('name')->implode(', ');
        $this->testResult = $result['ai']
            ? 'AI answer: '.($result['message'] ?: '(no message)').' — '.$names
            : 'The AI did not answer, so shoppers would see plain search matches: '.$names.'. Check the key and model; the reason is in the log (storage/logs).';
    }

    public function render(SettingsRepository $s, ShoppingAssistant $assistant): View
    {
        return view('livewire.admin.settings.ai', [
            'providers' => ProviderManager::PROVIDERS,
            'keySaved' => filled($s->get('ai.api_key')),
            'enabled' => $assistant->enabled(),
            'ready' => $assistant->ready(),
            'used' => $assistant->callsThisMonth(),
            'defaultModel' => AnthropicProvider::DEFAULT_MODEL,
            'tones' => PromptBuilder::TONES,
            'whatsappSet' => filled($s->get('business.whatsapp')),
        ]);
    }
}
