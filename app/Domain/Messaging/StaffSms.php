<?php

namespace App\Domain\Messaging;

use App\Domain\Access\AuditLogger;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Support\Phone;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * A message typed by staff to one customer (customer page, incomplete checkouts,
 * carts). Goes through the normal SMS layer, so it is logged like every SMS.
 *
 * Guard rails: text 1–MAX_LENGTH characters, at most PER_STAFF_HOUR messages per
 * staff member per hour and PER_PHONE_DAY messages to the same number per day
 * (so nobody is spammed and the SMS balance is safe). Every send is audit-logged.
 * The caller checks the permission; the phone number always comes from the
 * server (never from the browser).
 */
class StaffSms
{
    public const EVENT = 'staff_message';

    public const MAX_LENGTH = 300;

    public const PER_STAFF_HOUR = 30;

    public const PER_PHONE_DAY = 3;

    public function __construct(private SmsService $sms, private AuditLogger $audit) {}

    /** @throws StaffSmsException */
    public function send(User $staff, string $phone, string $text, ?Model $subject = null, string $context = 'customer'): SmsMessage
    {
        $text = trim((string) preg_replace('/[^\P{C}\n]+/u', '', $text));
        $phone = Phone::normalize($phone) ?? throw new StaffSmsException('This customer has no valid mobile number.');

        if ($text === '') {
            throw new StaffSmsException('Write the message first.');
        }
        if (mb_strlen($text) > self::MAX_LENGTH) {
            throw new StaffSmsException('Keep the message under '.self::MAX_LENGTH.' characters.');
        }
        if (! $this->sms->isAvailable()) {
            throw new StaffSmsException('SMS is not set up yet. Add your SMS provider in Settings → SMS.');
        }

        $staffKey = 'staff-sms:user:'.$staff->id;
        $phoneKey = 'staff-sms:phone:'.$phone;
        if (RateLimiter::tooManyAttempts($staffKey, self::PER_STAFF_HOUR)) {
            throw new StaffSmsException('You have sent many messages in the last hour. Please wait a little.');
        }
        if (RateLimiter::tooManyAttempts($phoneKey, self::PER_PHONE_DAY)) {
            throw new StaffSmsException('This number already got '.self::PER_PHONE_DAY.' messages from the shop today. Please call instead.');
        }
        RateLimiter::hit($staffKey, 3600);
        RateLimiter::hit($phoneKey, 86400);

        $message = $this->sms->send($phone, $text, self::EVENT);
        if ($message === null) {
            throw new StaffSmsException('The message was not sent. Please try again.');
        }

        $this->audit->log('customer.sms_sent', $subject, [], [
            'context' => $context,
            'sms_id' => $message->id,
            'length' => mb_strlen($text),
            'status' => $message->status,
        ]);

        if ($message->status === 'limited') {
            throw new StaffSmsException('Not sent: the SMS limit or budget is used up (Settings → SMS).');
        }
        if ($message->status !== 'sent') {
            throw new StaffSmsException('The SMS provider did not accept the message: '.Str::limit((string) $message->error, 120));
        }

        return $message;
    }
}
