<?php

namespace App\Domain\Messaging;

use App\Domain\Messaging\Contracts\SmsGateway;
use App\Domain\Messaging\Gateways\HttpSmsGateway;
use Illuminate\Support\Facades\Cache;

/** The SMS providers the owner added in Settings → SMS: whom to ask, in what order, and what happens when one fails. */
final class SmsProviders
{
    /** A provider with a temporary problem is tried last for this long, so customers do not wait for it every time. */
    private const PAUSE_MINUTES = 5;

    public static function label(string $id): string
    {
        $row = AccountList::sms()->find($id);

        return $row ? (string) $row['name'] : ($id === 'log' ? 'Log' : 'A deleted provider');
    }

    public static function fallback(): bool
    {
        return (bool) settings('sms.fallback', true);
    }

    /**
     * The gateways for one message, in the order to try them. Providers that are not set up completely are left out;
     * when none is ready, the first one that is on is returned, so the message log can say what is missing.
     *
     * @return list<SmsGateway>
     */
    public static function gateways(): array
    {
        $on = [];
        foreach (AccountList::sms()->all() as $row) {
            if ($row['on']) {
                $on[] = self::gateway($row);
            }
        }
        $ready = array_values(array_filter($on, fn (SmsGateway $g) => $g->isConfigured()));
        if ($ready === []) {
            return array_slice($on, 0, 1);
        }
        if (! self::fallback()) {
            return [$ready[0]];
        }
        usort($ready, fn (SmsGateway $a, SmsGateway $b) => self::isPaused($a->key()) <=> self::isPaused($b->key()));

        return $ready;
    }

    /** @param array<string, mixed> $row */
    public static function gateway(array $row): SmsGateway
    {
        $list = AccountList::sms();
        $id = (string) $row['id'];

        return new HttpSmsGateway(
            key: $id,
            url: (string) ($row['url'] ?? ''),
            method: (string) ($row['method'] ?? 'form'),
            fields: HttpSmsGateway::parse((string) ($row['fields'] ?? '')) ?? [],
            headers: HttpSmsGateway::parse((string) ($row['headers'] ?? '')) ?? [],
            success: (string) ($row['success'] ?? ''),
            apiKey: $list->secret($id, 'api_key'),
            apiSecret: $list->secret($id, 'api_secret'),
            senderId: (string) ($row['sender_id'] ?? ''),
        );
    }

    public static function pause(string $id): void
    {
        Cache::put('sms-paused:'.$id, true, now()->addMinutes(self::PAUSE_MINUTES));
    }

    public static function isPaused(string $id): bool
    {
        return (bool) Cache::get('sms-paused:'.$id, false);
    }

    public static function resume(string $id): void
    {
        Cache::forget('sms-paused:'.$id);
    }
}
