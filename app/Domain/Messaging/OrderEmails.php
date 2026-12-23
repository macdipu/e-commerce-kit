<?php

namespace App\Domain\Messaging;

use App\Domain\Messaging\Models\EmailMessage;

/**
 * Which e-mails customers can get about their order, and whether they are on (Settings → Email).
 * All off until the owner switches them on: an update must never start writing to customers by itself.
 */
final class OrderEmails
{
    /** "Order received" e-mails to one address a day: anybody can type a stranger's address at checkout. */
    public const PLACED_PER_ADDRESS_DAY = 3;

    /** Default for "mail.daily_limit". Small mail accounts stop at about this many a day. */
    public const DAILY_LIMIT = 400;

    public const EVENTS = [
        'order_placed' => ['Order confirmation', 'When the order is placed'],
        'order_ready' => ['Ready to collect', 'When an order the customer collects from the shop is ready'],
        'order_shipped' => ['Shipping update', 'When the parcel is sent, with its tracking number'],
        'order_delivered' => ['Order delivered', 'When the parcel is delivered'],
        'order_cancelled' => ['Order cancelled', 'When the order is cancelled'],
        'review_request' => ['Review request after delivery', 'Three days after delivery, once, unless something was sent back'],
        'request_answered' => ['Answer to a request', 'When you accept or refuse a cancel, return or exchange request'],
    ];

    /** Days after delivery; "mail.review_days" changes it. */
    public static function reviewDays(): int
    {
        return max(1, min(60, (int) settings('mail.review_days', 3)));
    }

    /** The owner's own sentence for this e-mail, instead of ours. */
    public static function ownText(string $event): ?string
    {
        return trim((string) settings('mail.text_'.$event, '')) ?: null;
    }

    public static function isEnabled(string $event): bool
    {
        return isset(self::EVENTS[$event]) && (bool) settings('mail.notify_'.$event, false);
    }

    /** False while e-mails would only be written to the log file: customers' order links do not belong there. */
    public static function canSend(): bool
    {
        $saved = settings('mail.mailer');

        return $saved === null ? config('mail.default') !== 'log' : $saved === 'smtp' && filled(settings('mail.host'));
    }

    public static function dailyLimit(): int
    {
        return max(1, (int) settings('mail.daily_limit', self::DAILY_LIMIT));
    }

    public static function dailyLimitReached(): bool
    {
        return EmailMessage::query()->where('created_at', '>=', now()->startOfDay())->count() >= self::dailyLimit();
    }

    public static function addressHash(string $address): string
    {
        return hash('sha256', mb_strtolower(trim($address)));
    }

    public static function placedTodayTo(string $address): int
    {
        return EmailMessage::query()->where('address_hash', self::addressHash($address))->where('event', 'order_placed')
            ->where('created_at', '>=', now()->startOfDay())->count();
    }
}
