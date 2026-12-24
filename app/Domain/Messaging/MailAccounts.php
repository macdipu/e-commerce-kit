<?php

namespace App\Domain\Messaging;

use App\Domain\Settings\SettingsRepository;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Mail;

/** The email accounts (SMTP) the owner added in Settings → Email, as Laravel mailers. The next one is used when one fails. */
final class MailAccounts
{
    /** Name of the mailer that tries the accounts one after the other. */
    public const FAILOVER = 'failover';

    /** Seconds to wait for one mail server when another can take over. */
    private const TIMEOUT = 15;

    public static function mailer(string $id): string
    {
        return 'account_'.$id;
    }

    /**
     * Mailer settings for config('mail'), or [] when real sending is off or no account is on.
     *
     * @return array<string, mixed>
     */
    public static function config(SettingsRepository $s): array
    {
        if ($s->get('mail.mailer') !== 'smtp') {
            return [];
        }
        $list = AccountList::mail($s);
        $out = $use = [];
        foreach ($list->all() as $row) {
            $mailer = self::mailer($row['id']);
            if ($row['on']) {
                $use[] = $mailer;
            }
            $out['mail.mailers.'.$mailer] = [
                'transport' => 'smtp',
                'local_domain' => config('mail.mailers.smtp.local_domain'),
                'timeout' => null,
                'scheme' => ($row['encryption'] ?? 'tls') === 'ssl' ? 'smtps' : 'smtp',
                'host' => $row['host'],
                'port' => (int) (($row['port'] ?? null) ?: 587),
                'username' => ($row['username'] ?? null) ?: null,
                'password' => $list->secret($row['id'], 'password') ?: null,
            ];
        }
        if ($use === []) {
            return [];
        }
        if (count($use) === 1 || ! $s->get('mail.fallback', true)) {
            return ['mail.default' => $use[0]] + $out;
        }
        foreach ($use as $mailer) {
            $out['mail.mailers.'.$mailer]['timeout'] = self::TIMEOUT;
        }

        return [
            'mail.default' => self::FAILOVER,
            'mail.mailers.'.self::FAILOVER => ['transport' => 'failover', 'mailers' => $use, 'retry_after' => 60],
        ] + $out;
    }

    /** Forget open mailers, so the next email uses the accounts as they are saved now. */
    public static function purge(): void
    {
        $manager = Mail::getFacadeRoot(); // a stand-in during tests
        if ($manager instanceof MailManager) {
            foreach (array_keys((array) config('mail.mailers')) as $mailer) {
                $manager->purge((string) $mailer);
            }
        }
    }

    /** What went wrong, for the owner. The framework only says "All transports failed." when every account did. */
    public static function reason(string $error): string
    {
        return str_starts_with($error, 'All transports failed')
            ? 'Every email account failed. Use "Send test email" on each one in Settings → Email to see why.'
            : $error;
    }
}
