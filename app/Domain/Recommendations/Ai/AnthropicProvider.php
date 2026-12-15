<?php

namespace App\Domain\Recommendations\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\RateLimitException;

/**
 * Claude (Anthropic) through the official PHP SDK, with structured output
 * (JSON schema) so the answer always has the expected shape. Low effort keeps
 * it quick and cheap.
 */
class AnthropicProvider implements LlmProvider
{
    public const DEFAULT_MODEL = 'claude-opus-5-5';

    /** @return array{type: 'json_schema', schema: array<string, mixed>} */
    public static function outputFormat(): array
    {
        return ['type' => 'json_schema', 'schema' => [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['message', 'products'],
            'properties' => [
                'message' => ['type' => 'string', 'description' => 'A short, friendly answer (at most two sentences) in the language of the shopper.'],
                'products' => [
                    'type' => 'array',
                    'description' => 'The best matching products, best first. Empty if nothing fits.',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['id', 'reason'],
                        'properties' => [
                            'id' => ['type' => 'integer', 'description' => 'The id of a product from the given list. Never an id that is not in the list.'],
                            'reason' => ['type' => 'string', 'description' => 'One short sentence, in the language of the shopper, on why this product fits.'],
                        ],
                    ],
                ],
            ],
        ]];
    }

    public function __construct(private string $apiKey, private string $model = self::DEFAULT_MODEL, private ?Client $client = null) {}

    public function key(): string
    {
        return 'anthropic';
    }

    public function pick(string $systemPrompt, string $question, array $candidates, int $limit): AssistantAnswer
    {
        $client = $this->client ?? new Client(apiKey: $this->apiKey, requestOptions: ['timeout' => 25, 'maxRetries' => 1]);

        try {
            $message = $client->messages->create(
                model: $this->model,
                maxTokens: 4000,
                system: $systemPrompt,
                messages: [['role' => 'user', 'content' => PromptBuilder::userMessage($question, $candidates, $limit)]],
                outputConfig: ['format' => self::outputFormat(), 'effort' => 'low'],
            );
        } catch (AuthenticationException) {
            throw new LlmException('The Anthropic API key was rejected.');
        } catch (RateLimitException) {
            throw new LlmException('Anthropic rate limit reached.');
        } catch (APIStatusException $e) {
            throw new LlmException('Anthropic error: '.$e->type->value);
        } catch (APIConnectionException) {
            throw new LlmException('Could not reach Anthropic.');
        }

        // A declined request (stop_reason "refusal") or a cut-off answer: use plain search results instead.
        if ($message->stopReason !== 'end_turn') {
            throw new LlmException('No usable answer (stop reason: '.$message->stopReason.').');
        }

        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $data = json_decode($block->text, true);
                if (is_array($data)) {
                    return AssistantAnswer::fromArray($data);
                }
            }
        }

        throw new LlmException('The answer did not match the expected format.');
    }
}
