<?php

namespace App\Domain\Recommendations\Ai;

/**
 * An AI model that picks products for a shopper's question.
 *
 * It only ever sees the candidate products the database found, and may only
 * answer with their ids. The caller discards unknown ids and re-reads every
 * product (price, stock) from the database, so the model can never invent
 * a product or a price.
 */
interface LlmProvider
{
    public function key(): string;

    /**
     * @param  list<array{id: int, text: string}>  $candidates
     *
     * @throws LlmException
     */
    public function pick(string $systemPrompt, string $question, array $candidates, int $limit): AssistantAnswer;
}
