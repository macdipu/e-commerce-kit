<?php

namespace App\Console\Commands;

use App\Domain\Messaging\Jobs\SendOrderEmail;
use App\Domain\Messaging\MailAccounts;
use App\Domain\Messaging\Models\EmailMessage;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Messaging\SendingLimits;
use App\Domain\Messaging\SmsService;
use App\Domain\Messaging\SmsTemplates;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ecom:send-waiting')]
#[Description('Send order SMS and emails that waited for room in a sending limit (Settings → SMS, Settings → Email).')]
class SendWaitingMessages extends Command
{
    /** Per run (every five minutes), so a big backlog does not block the scheduler. */
    private const PER_RUN = 100;

    public function handle(SmsService $sms): int
    {
        $limits = SendingLimits::sms();
        $waiting = SmsMessage::query()->where('status', 'waiting');
        (clone $waiting)->when($limits->waits(), fn ($q) => $q->where('created_at', '<', $limits->waitingSince()))->update(['status' => 'limited']);
        $sent = 0;
        foreach ($sms->isAvailable() ? $waiting->oldest('id')->limit(self::PER_RUN)->get() : [] as $message) {
            if (! SmsTemplates::isEnabled($message->event)) {
                $message->forceFill(['status' => 'limited'])->save();

                continue;
            }
            if (! $sms->hasRoom($message->body)) {
                break;
            }
            $sent += $sms->deliver($message)->status === 'sent' ? 1 : 0;
        }

        $limits = SendingLimits::mail();
        $waiting = EmailMessage::query()->where('status', 'waiting');
        (clone $waiting)->when($limits->waits(), fn ($q) => $q->where('created_at', '<', $limits->waitingSince()))->update(['status' => 'limited']);
        $emails = 0;
        foreach (MailAccounts::hasRoom() ? $waiting->oldest('id')->limit(self::PER_RUN)->get() : [] as $message) {
            if ($job = SendOrderEmail::fromKey($message->dedupe_key)) {
                dispatch($job);
                $emails++;
            }
        }
        $this->info("SMS sent: {$sent}. Emails started: {$emails}.");

        return self::SUCCESS;
    }
}
