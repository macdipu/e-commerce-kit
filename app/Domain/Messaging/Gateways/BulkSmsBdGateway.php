<?php

namespace App\Domain\Messaging\Gateways;

use App\Domain\Messaging\Contracts\SmsGateway;
use App\Domain\Messaging\SmsResult;
use App\Domain\Support\Phone;
use Illuminate\Support\Facades\Http;

/**
 * Bulk SMS BD (bulksmsbd.net): the only SMS provider built in, because it is the one we have used
 * and tested end to end. Not a sponsorship. See docs/guides/SMS.md and docs/research/sms.md.
 * The API returns HTTP 200 even on errors; the outcome is in `response_code`
 * (202 = accepted by the gateway). Only 1005 and network errors are retried.
 * Bangla text is sent with type=unicode (verify with a real test SMS — R3).
 */
class BulkSmsBdGateway implements SmsGateway
{
    private const ENDPOINT = 'https://bulksmsbd.net/api/smsapi';

    private const BALANCE_ENDPOINT = 'https://bulksmsbd.net/api/getBalanceApi';

    /** Bulk SMS BD response codes (from their API page), in plain words for the shop owner. */
    private const ERRORS = [
        1001 => 'Invalid phone number',
        1002 => 'Sender ID is not correct or is disabled',
        1003 => 'Required fields missing (check API key and sender ID)',
        1005 => 'Provider internal error',
        1006 => 'Balance validity not available (recharge to extend it)',
        1007 => 'Insufficient SMS balance',
        1011 => 'API key not recognised',
        1012 => 'Masking SMS must be sent in Bangla',
        1013 => 'This sender ID has no gateway on your API key',
        1014 => 'Sender type not found for this sender ID',
        1015 => 'This sender ID has no active gateway on your API key',
        1016 => 'No active price set for this sender ID (contact Bulk SMS BD)',
        1017 => 'No price set for this sender ID (contact Bulk SMS BD)',
        1018 => 'Your Bulk SMS BD account is disabled',
        1019 => 'The price for this sender type is disabled on your account',
        1020 => 'Parent account not found (contact Bulk SMS BD)',
        1021 => 'Parent account has no active price (contact Bulk SMS BD)',
        1031 => 'Your Bulk SMS BD account is not verified yet',
        1032 => 'Server IP is not whitelisted in your Bulk SMS BD account',
    ];

    public function __construct(private readonly ?string $apiKey, private readonly ?string $senderId) {}

    public function key(): string
    {
        return 'bulksmsbd';
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey) && filled($this->senderId);
    }

    public function send(string $phone, string $message): SmsResult
    {
        if (! $this->isConfigured()) {
            return SmsResult::fail('Bulk SMS BD is not configured (API key / sender ID).');
        }

        $response = Http::asForm()->timeout(15)->connectTimeout(5)->post(self::ENDPOINT, [
            'api_key' => $this->apiKey,
            'senderid' => $this->senderId,
            'number' => Phone::toE164Digits($phone),
            'message' => $message,
            'type' => self::isUnicode($message) ? 'unicode' : 'text',
        ]);

        if ($response->serverError()) {
            return SmsResult::fail('Provider HTTP '.$response->status(), retryable: true);
        }

        $body = (array) $response->json();
        $code = (int) ($body['response_code'] ?? 0);
        $safe = ['response_code' => $code, 'message' => $body['success_message'] ?? $body['error_message'] ?? null];

        if ($code === 202) {
            return SmsResult::ok($safe);
        }

        return SmsResult::fail(self::ERRORS[$code] ?? ('Provider error '.$code), retryable: $code === 1005, response: $safe);
    }

    /** Remaining balance, or null if unavailable. */
    public function balance(): ?float
    {
        if (! $this->isConfigured()) {
            return null;
        }
        $body = (array) Http::timeout(10)->get(self::BALANCE_ENDPOINT, ['api_key' => $this->apiKey])->json();

        return isset($body['balance']) && is_numeric($body['balance']) ? (float) $body['balance'] : null;
    }

    /** Anything outside 7-bit ASCII (e.g. Bangla) must be sent as Unicode. */
    public static function isUnicode(string $text): bool
    {
        return preg_match('/[^\x00-\x7F]/', $text) === 1;
    }
}
