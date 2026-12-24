<?php

namespace App\Domain\Messaging\Gateways;

/**
 * Providers often repeat the request in their answer: the API key, the phone number and the message itself, which
 * may be a verification code. The answer is kept in the SMS log, so all of that is taken out first.
 */
trait CleansAnswers
{
    /** @param list<string> $keys */
    private static function clean(string $answer, array $keys, string $phone, string $message): string
    {
        $secrets = [];
        foreach ([...$keys, $message] as $text) {
            if ($text !== '') {
                array_push($secrets, $text, rawurlencode($text), urlencode($text),
                    trim((string) json_encode($text), '"'), trim((string) json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '"'));
            }
        }
        // Codes and other numbers of the message, however the provider wrote the text around them.
        preg_match_all('/\d{4,}/', $message.' '.$phone, $numbers);
        $answer = str_replace([...$secrets, ...$numbers[0]], '•••', mb_scrub($answer));

        return mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', strip_tags($answer))), 0, 160, '…');
    }
}
