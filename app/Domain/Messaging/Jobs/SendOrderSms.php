<?php

namespace App\Domain\Messaging\Jobs;

use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Messaging\SmsService;
use App\Domain\Messaging\SmsTemplates;
use App\Domain\Orders\Models\Order;
use App\Domain\Settings\SettingsRepository;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Sends one customer notification in the background.
 * - Dedupe key "order.{id}.{event}" → never sent twice, even if the job repeats.
 * - Retries (1 min, 5 min, 30 min) only for temporary problems (network, provider down).
 * - Daily limits: a few "order placed" SMS per number, and a shop-wide total for all automatic SMS.
 */
class SendOrderSms implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** At most this many "order placed" SMS to one number per day (orders placed by shoppers). */
    public const PLACED_PER_PHONE_DAY = 3;

    /** Default for the shop-wide daily limit on automatic customer SMS. */
    public const DAILY_LIMIT_DEFAULT = 2000;

    /** Not counted toward the shop-wide limit: sign-in codes have their own limits (OtpLimits); "test" is the owner's test message. */
    private const NOT_COUNTED = ['otp', 'test'];

    public int $tries = 4;

    public function __construct(public int $orderId, public string $event) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 1800];
    }

    public function handle(SmsService $sms): void
    {
        app(SettingsRepository::class)->refresh(); // a worker runs for hours: use the limits and texts as they are saved now
        if (! SmsTemplates::isEnabled($this->event) || ! $sms->isAvailable()) {
            return;
        }
        $order = Order::query()->with('shipments')->find($this->orderId);
        if (! $order) {
            return;
        }

        $key = 'order.'.$order->id.'.'.$this->event;
        $message = SmsMessage::query()->where('dedupe_key', $key)->first();

        if ($message === null) {
            // A new message: check the daily limits first, so fake orders cannot drain the SMS balance.
            // Orders typed in by staff are trusted and skip the per-number limit.
            if ($this->event === 'order_placed' && $order->created_by === null
                && self::placedSentTodayTo((string) $order->shipping_phone) >= self::PLACED_PER_PHONE_DAY) {
                Log::info('Order SMS skipped: this number already got its "order placed" messages for today', ['order' => $order->order_number]);

                return;
            }
            if (self::dailyLimitReached()) {
                return;
            }
            $message = $sms->send($order->shipping_phone, SmsTemplates::render($this->event, $order), $this->event, $key, $order->id);
        } elseif ($message->status === 'failed' && self::retryable($message)) {
            $message = $sms->deliver($message);
        } else {
            return; // already sent (or permanently failed)
        }

        if ($message && $message->status === 'failed' && self::retryable($message) && $this->attempts() < $this->tries) {
            $this->release($this->backoff()[min($this->attempts() - 1, 2)]);
        }
    }

    /** "Order placed" messages sent to one number today. */
    public static function placedSentTodayTo(string $phone): int
    {
        return SmsMessage::query()->where('phone', $phone)->where('event', 'order_placed')
            ->where('created_at', '>=', now()->startOfDay())->count();
    }

    /**
     * Shop-wide limit on automatic customer SMS per day (order updates, back-in-stock and
     * pre-order messages). High by default; an owner can change it with the setting "sms.daily_limit".
     */
    public static function dailyLimit(): int
    {
        return max(1, (int) settings('sms.daily_limit', self::DAILY_LIMIT_DEFAULT));
    }

    /** Automatic customer SMS logged today (counted from the SMS log, so it survives restarts). */
    public static function automaticSentToday(): int
    {
        return SmsMessage::query()->where('created_at', '>=', now()->startOfDay())
            ->whereNotIn('event', self::NOT_COUNTED)->where('status', '!=', 'limited')->count();
    }

    /** How many more automatic SMS may go out today. */
    public static function dailyRoom(): int
    {
        return max(0, self::dailyLimit() - self::automaticSentToday());
    }

    /** True when today's shop-wide limit is used up (writes one warning to the log per day). */
    public static function dailyLimitReached(): bool
    {
        if (self::dailyRoom() > 0) {
            return false;
        }
        self::warnDailyLimit();

        return true;
    }

    public static function warnDailyLimit(): void
    {
        // Cache::add is true only the first time today, so the log is not flooded.
        if (Cache::add('sms-daily-limit-warned:'.now()->toDateString(), true, now()->endOfDay())) {
            Log::warning('Daily SMS limit reached: no more automatic customer SMS will be sent today. Raise the "sms.daily_limit" setting if this is real traffic.', ['limit' => self::dailyLimit()]);
        }
    }

    public static function retryable(SmsMessage $message): bool
    {
        // "retry": at least one of the providers had only a temporary problem.
        return ($message->provider_response['retry'] ?? false) === true;
    }
}
