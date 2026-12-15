<?php

namespace App\Domain\Recommendations\Ai;

use App\Domain\Settings\AppMode;

/**
 * Settings ("ai.*"): provider (none|anthropic|openai_compatible|mock),
 * api_key (secret), model, base_url (OpenAI-compatible only),
 * monthly_limit (answers per month, default 500).
 * No key → no provider → the assistant is hidden; related products still work.
 */
class ProviderManager
{
    public const PROVIDERS = [
        'none' => 'Off',
        'anthropic' => 'Claude (Anthropic)',
        'openai_compatible' => 'OpenAI-compatible (OpenAI, OpenRouter, Groq, Ollama…)',
        'mock' => 'Demo assistant (demo mode only, no AI)',
    ];

    public function provider(): ?LlmProvider
    {
        $key = (string) settings('ai.api_key', '');

        return match ((string) settings('ai.provider', 'none')) {
            'anthropic' => $key !== '' ? new AnthropicProvider($key, (string) (settings('ai.model') ?: AnthropicProvider::DEFAULT_MODEL)) : null,
            'openai_compatible' => $key !== '' && filled(settings('ai.base_url')) && filled(settings('ai.model'))
                ? new OpenAiCompatibleProvider($key, (string) settings('ai.model'), (string) settings('ai.base_url')) : null,
            'mock' => AppMode::isDemo() ? new MockProvider : null,
            default => null,
        };
    }

    public function enabled(): bool
    {
        return $this->provider() !== null;
    }
}
