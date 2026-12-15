<?php

namespace App\Domain\Agents;

use Illuminate\Http\Request;

/**
 * Tells whether a request comes from an AI agent acting for a person (ChatGPT, Claude,
 * Gemini, Perplexity, Grok…), so the order can be labelled in Admin → Orders.
 *
 * Honest limits: this reads what the agent SAYS about itself (its browser name, the
 * "Signature-Agent" header, or the name it sends to the ordering API). It is not proof.
 * Agents that drive the shopper's own Chrome look like a normal visitor and are not seen.
 * Nothing here changes prices, fraud checks or limits: an agent gets no extra trust.
 */
final class AgentDetector
{
    /** Words in the browser name (User-Agent) → the assistant's name. Checked in this order. */
    private const USER_AGENTS = [
        'Claude-Agent' => 'Claude', 'Claude-User' => 'Claude',
        'ChatGPT-User' => 'ChatGPT', 'ChatGPT Agent' => 'ChatGPT', 'OpenAI-Operator' => 'ChatGPT',
        'Google-Agent' => 'Gemini',
        'Perplexity-User' => 'Perplexity', 'Perplexity' => 'Perplexity',
        'MistralAI-User' => 'Mistral',
        'GrokBot' => 'Grok', 'xAI-SearchBot' => 'Grok',
        'meta-externalfetcher' => 'Meta AI',
    ];

    /** Addresses in the "Signature-Agent" header (Web Bot Auth) → the assistant's name. */
    private const SIGNATURE_AGENTS = [
        'chatgpt.com' => 'ChatGPT', 'openai.com' => 'ChatGPT',
        'agent.bot.goog' => 'Gemini', 'claude.com' => 'Claude', 'anthropic.com' => 'Claude',
        'perplexity.ai' => 'Perplexity', 'x.ai' => 'Grok',
    ];

    /**
     * @param  string  $via  browser (the normal checkout page), api or mcp
     * @return array{name: string, via: string}|null null when nothing says "agent"
     */
    public static function detect(Request $request, string $via = 'browser', ?string $declaredName = null): ?array
    {
        $name = self::fromHeaders($request);

        // The ordering API and MCP are only used by programs, so every order through them is an agent order.
        if ($via !== 'browser') {
            $name ??= self::clean($declaredName) ?? self::clean($request->header('X-Agent-Name')) ?? 'AI agent';
        }

        return $name === null ? null : ['name' => $name, 'via' => $via];
    }

    private static function fromHeaders(Request $request): ?string
    {
        $signature = strtolower((string) $request->header('Signature-Agent'));
        if ($signature !== '') {
            foreach (self::SIGNATURE_AGENTS as $host => $name) {
                if (str_contains($signature, $host)) {
                    return $name;
                }
            }
        }

        $ua = (string) $request->userAgent();
        foreach (self::USER_AGENTS as $needle => $name) {
            if (stripos($ua, $needle) !== false) {
                return $name;
            }
        }

        return null;
    }

    /** A short, safe name typed by a program: letters, digits, spaces, dots and dashes only. */
    public static function clean(?string $name): ?string
    {
        $name = trim((string) preg_replace('/[^\p{L}\p{N} ._\-]+/u', '', (string) $name));
        $name = mb_substr($name, 0, 40);

        return $name === '' ? null : $name;
    }
}
