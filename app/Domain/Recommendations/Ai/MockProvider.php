<?php

namespace App\Domain\Recommendations\Ai;

use App\Domain\Settings\AppMode;

/** Demo-only stand-in: ranks candidates by shared words. No network, no cost. */
class MockProvider implements LlmProvider
{
    public function key(): string
    {
        return 'mock';
    }

    public function pick(string $systemPrompt, string $question, array $candidates, int $limit): AssistantAnswer
    {
        AppMode::assertDemo('The demo AI assistant');

        $words = array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question)) ?: [], fn ($w) => mb_strlen($w) >= 3);
        $scored = array_map(function ($c) use ($words) {
            $text = mb_strtolower($c['text']);
            $score = 0;
            foreach ($words as $w) {
                $score += substr_count($text, $w);
            }

            return ['id' => $c['id'], 'score' => $score];
        }, $candidates);
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);

        $picks = array_map(fn ($s) => ['id' => $s['id'], 'reason' => __('Matches what you asked for (demo assistant).')], array_slice($scored, 0, $limit));

        return new AssistantAnswer(__('Here are some products that may suit you. (Demo assistant — no real AI is used.)'), $picks);
    }
}
