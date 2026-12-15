<?php

namespace App\Domain\Recommendations\Ai;

/** What a provider returned, before validation against the candidates. */
final class AssistantAnswer
{
    /**
     * @param  list<array{id: int, reason: string}>  $picks
     */
    public function __construct(public readonly string $message, public readonly array $picks) {}

    /** Build from decoded JSON, ignoring anything malformed. */
    public static function fromArray(array $data): self
    {
        $picks = [];
        foreach ((array) ($data['products'] ?? []) as $p) {
            if (is_array($p) && isset($p['id']) && is_numeric($p['id'])) {
                $picks[] = ['id' => (int) $p['id'], 'reason' => is_string($p['reason'] ?? null) ? $p['reason'] : ''];
            }
        }

        return new self(is_string($data['message'] ?? null) ? $data['message'] : '', $picks);
    }
}
