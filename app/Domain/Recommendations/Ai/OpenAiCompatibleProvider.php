<?php

namespace App\Domain\Recommendations\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Any provider that speaks the OpenAI "chat completions" format (OpenAI,
 * OpenRouter, Groq, a local Ollama…). For Claude use AnthropicProvider, which
 * uses Anthropic's own SDK. JSON mode is requested; the reply is still checked.
 */
class OpenAiCompatibleProvider implements LlmProvider
{
    public function __construct(private string $apiKey, private string $model, private string $baseUrl) {}

    public function key(): string
    {
        return 'openai_compatible';
    }

    public function pick(string $systemPrompt, string $question, array $candidates, int $limit): AssistantAnswer
    {
        try {
            $response = Http::withToken($this->apiKey)->acceptJson()->timeout(25)
                ->post(rtrim($this->baseUrl, '/').'/chat/completions', [
                    'model' => $this->model,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt."\n\n".PromptBuilder::JSON_SHAPE],
                        ['role' => 'user', 'content' => PromptBuilder::userMessage($question, $candidates, $limit)],
                    ],
                ]);
        } catch (ConnectionException) {
            throw new LlmException('Could not reach the AI provider.');
        }

        if (! $response->successful()) {
            throw new LlmException('AI provider error: HTTP '.$response->status());
        }

        $content = (string) $response->json('choices.0.message.content', '');
        $data = json_decode($content, true);
        if (! is_array($data)) {
            throw new LlmException('The AI provider did not return JSON.');
        }

        return AssistantAnswer::fromArray($data);
    }
}
