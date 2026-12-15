<?php

namespace App\Domain\Messaging;

use App\Domain\Messaging\Contracts\SmsGateway;
use App\Domain\Messaging\Gateways\BulkSmsBdGateway;
use App\Domain\Messaging\Gateways\LogSmsGateway;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Settings\AppMode;
use App\Domain\Support\Phone;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

/**
 * Sends SMS through the configured gateway and logs every message.
 *  - demo mode: the "log" driver (messages appear in storage/logs)
 *  - production: Bulk SMS BD (API key + sender ID from Settings or .env)
 * Duplicate sends are prevented by `dedupeKey`.
 */
class SmsService
{
    public function gateway(): SmsGateway
    {
        // Tests (and future drivers) can bind their own gateway, e.g. a recording mock.
        if (app()->bound(SmsGateway::class)) {
            return app(SmsGateway::class);
        }

        $driver = (string) settings('sms.driver', AppMode::isDemo() ? 'log' : 'bulksmsbd');

        if ($driver === 'log' && AppMode::isDemo()) {
            return new LogSmsGateway;
        }

        return new BulkSmsBdGateway(settings('sms.bulksmsbd_api_key'), settings('sms.bulksmsbd_sender_id'));
    }

    public function isAvailable(): bool
    {
        return $this->gateway()->isConfigured();
    }

    /**
     * Send now (used for OTP). Returns the logged message, or null if a message
     * with the same dedupe key was already sent.
     */
    public function send(string $phone, string $body, string $event, ?string $dedupeKey = null, ?int $orderId = null, ?string $logBody = null): ?SmsMessage
    {
        $phone = Phone::normalize($phone) ?? throw new \InvalidArgumentException('Invalid phone number.');
        $gateway = $this->gateway();

        try {
            $message = (new SmsMessage)->forceFill([
                'phone' => $phone,
                'event' => $event,
                // Secrets such as verification codes are never stored in the log.
                'body' => $logBody ?? $body,
                'provider' => $gateway->key(),
                'status' => 'queued',
                'dedupe_key' => $dedupeKey,
                'order_id' => $orderId,
            ]);
            $message->save();
        } catch (UniqueConstraintViolationException) {
            return null; // already sent
        }

        return $this->attempt($message, $body, $gateway);
    }

    /** Re-send a logged message (retry). */
    public function deliver(SmsMessage $message, ?SmsGateway $gateway = null): SmsMessage
    {
        return $this->attempt($message, $message->body, $gateway ?? $this->gateway());
    }

    private function attempt(SmsMessage $message, string $text, SmsGateway $gateway): SmsMessage
    {
        $message->attempts++;

        try {
            $result = $gateway->send($message->phone, $text);
        } catch (Throwable $e) {
            $result = SmsResult::fail('Network error: '.class_basename($e), retryable: true);
        }

        $message->forceFill([
            'status' => $result->success ? 'sent' : 'failed',
            'provider_response' => $result->response ?: null,
            'error' => $result->error ? mb_substr($result->error, 0, 250) : null,
            'sent_at' => $result->success ? now() : null,
        ])->save();

        return $message;
    }
}
