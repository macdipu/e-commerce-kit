<?php

namespace App\Domain\Messaging;

use App\Domain\Messaging\Contracts\SmsGateway;
use App\Domain\Messaging\Gateways\LogSmsGateway;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Settings\AppMode;
use App\Domain\Support\Phone;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

/**
 * Sends SMS through the shop's providers and logs every message.
 *  - demo mode: the "log" driver (messages appear in storage/logs)
 *  - production: the providers the owner added in Settings → SMS, one after the other until one accepts (SmsProviders)
 * Duplicate sends are prevented by `dedupeKey`.
 */
class SmsService
{
    /**
     * The gateways to try for one message, first one first. Empty = no provider is on.
     *
     * @return list<SmsGateway>
     */
    public function gateways(): array
    {
        // Tests (and future drivers) can bind their own gateway, e.g. a recording mock.
        if (app()->bound(SmsGateway::class)) {
            return [app(SmsGateway::class)];
        }
        if ($this->onlyLogs()) {
            return [new LogSmsGateway];
        }

        return SmsProviders::gateways();
    }

    /** Demo shops write messages to the log until the owner switches that off. */
    public function onlyLogs(): bool
    {
        return AppMode::isDemo() && settings('sms.driver', 'log') === 'log';
    }

    public function isAvailable(): bool
    {
        return ($this->gateways()[0] ?? null)?->isConfigured() ?? false;
    }

    /** Can a verification code be sent now: a provider is ready and its limits and the budget have room? */
    public function canSendCodes(): bool
    {
        return $this->isAvailable() && $this->hasRoom('', urgent: true);
    }

    /** Has one of the providers room for this text? */
    public function hasRoom(string $text, bool $urgent = false): bool
    {
        $gateways = $this->gateways();

        return $gateways === [] || array_any($gateways, function (SmsGateway $gateway) use ($text, $urgent) {
            $row = AccountList::sms()->find($gateway->key());

            return $row === null || SendingLimits::sms()->fits($row, SmsParts::count($text), $urgent);
        });
    }

    /**
     * Send now (used for OTP). Returns the logged message, or null if a message
     * with the same dedupe key was already sent. `only` = just this provider (the owner's test message).
     */
    public function send(string $phone, string $body, string $event, ?string $dedupeKey = null, ?int $orderId = null, ?string $logBody = null, ?SmsGateway $only = null): ?SmsMessage
    {
        $phone = Phone::normalize($phone) ?? throw new \InvalidArgumentException('Invalid phone number.');
        $gateways = $only ? [$only] : $this->gateways();

        try {
            $message = (new SmsMessage)->forceFill([
                'phone' => $phone,
                'event' => $event,
                // Secrets such as verification codes are never stored in the log.
                'body' => $logBody ?? $body,
                'provider' => ($gateways[0] ?? null)?->key() ?? 'none',
                'status' => 'queued',
                'dedupe_key' => $dedupeKey,
                'order_id' => $orderId,
            ]);
            $message->save();
        } catch (UniqueConstraintViolationException) {
            return null; // already sent
        }

        return $this->attempt($message, $body, $gateways);
    }

    /** Re-send a logged message (retry). */
    public function deliver(SmsMessage $message): SmsMessage
    {
        return $this->attempt($message, $message->body, $this->gateways());
    }

    /** @param list<SmsGateway> $gateways */
    private function attempt(SmsMessage $message, string $text, array $gateways): SmsMessage
    {
        $message->attempts++;
        $result = SmsResult::fail('No SMS provider is switched on (Settings → SMS).');
        $used = null;
        $failed = $full = [];
        $retry = false;
        $limits = SendingLimits::sms();
        // Codes, and the owner's own test, may use the part of the limits that is kept back.
        $urgent = in_array($message->event, ['otp', 'test'], true);

        foreach ($gateways as $gateway) {
            $row = AccountList::sms()->find($gateway->key());
            $place = $row === null ? null : $limits->take($row, SmsParts::count($text), $urgent);
            if ($row !== null && $place === null) {
                $full[$gateway->key()] = 'limit reached';

                continue;
            }
            $used = $gateway->key();
            try {
                $result = $gateway->send($message->phone, $text);
            } catch (Throwable $e) {
                $result = SmsResult::fail('Network error: '.class_basename($e), retryable: true);
            }
            if ($result->success) {
                SmsProviders::resume($used);
                break;
            }
            if ($place) {
                $limits->giveBack($place);
            }
            $failed[$used] = (string) $result->error;
            if ($result->retryable) {
                $retry = true;
                SmsProviders::pause($used);
            }
        }

        if ($used === null && $full !== []) {
            // Nobody has room. Order messages wait or are skipped, as the owner chose; a code or a staff message never comes late.
            $message->forceFill([
                'provider' => (string) array_key_first($full),
                'status' => $limits->waits() && isset(SmsTemplates::events()[$message->event]) ? 'waiting' : 'limited',
                'error' => 'Sending limit reached (Settings → SMS).',
            ])->save();

            return $message;
        }

        // One provider: its own reason. Several: who said what.
        $why = $failed + $full;
        $error = count($why) > 1
            ? implode('; ', array_map(fn (string $key, string $text) => SmsProviders::label($key).': '.$text, array_keys($why), $why))
            : (string) $result->error;

        $message->forceFill([
            'provider' => $used ?? 'none', // the one that sent it, or the last one tried
            'status' => $result->success ? 'sent' : 'failed',
            'provider_response' => array_filter([
                ...$result->response,
                'retry' => ! $result->success && $retry,
                'failed_before' => $result->success ? array_map(fn (string $why) => mb_substr($why, 0, 250), $failed) : [],
            ], fn ($value) => $value !== false && $value !== []) ?: null,
            'error' => $result->success ? null : mb_substr($error, 0, 250),
            'sent_at' => $result->success ? now() : null,
        ])->save();

        return $message;
    }
}
