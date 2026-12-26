<?php

namespace App\Domain\Messaging\Jobs;

use App\Domain\Messaging\Mail\OrderMail;
use App\Domain\Messaging\MailAccounts;
use App\Domain\Messaging\Models\EmailMessage;
use App\Domain\Messaging\OrderEmails;
use App\Domain\Messaging\SendingLimits;
use App\Domain\Orders\Models\Order;
use App\Domain\Returns\Models\CustomerRequest;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Settings\SiteSettings;
use App\Domain\Support\CanonicalUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one e-mail about an order in the background: at most once (unique key), a few tries when the mail server
 * does not answer, and never an error for the shopper or the staff member whose click caused it.
 */
class SendOrderEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    public function __construct(public int $orderId, public string $event, public ?int $requestId = null, public ?string $answer = null) {}

    /** The same job again for an e-mail that waited (its unique key says which one it is). */
    public static function fromKey(string $key): ?self
    {
        return preg_match('/^order\.(\d+)\.([a-z_]+)(?:\.(\d+)\.(.*))?$/', $key, $m) === 1
            ? new self((int) $m[1], $m[2], isset($m[3]) ? (int) $m[3] : null, $m[4] ?? null)
            : null;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 1800];
    }

    public function handle(SettingsRepository $settings): void
    {
        $settings->refresh();
        if (! OrderEmails::isEnabled($this->event) || ! OrderEmails::canSend()) {
            return;
        }
        $order = Order::query()->with(['items.product', 'shipments'])->find($this->orderId);
        $address = trim((string) $order?->customer_email);
        if (! $order || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        $request = $this->requestId ? CustomerRequest::query()->where('order_id', $order->id)->find($this->requestId) : null;
        if ($this->requestId && ! $request) {
            return;
        }
        // The answer "yes, cancelled" already tells it: not two e-mails about one thing.
        if ($this->event === 'order_cancelled' && OrderEmails::isEnabled('request_answered')
            && CustomerRequest::query()->where('order_id', $order->id)->where('type', 'cancel')->where('status', 'done')->exists()) {
            return;
        }

        $message = $this->claim($order, $address);
        if (! $message) {
            return;
        }
        if (! MailAccounts::hasRoom()) {
            $this->full($message);

            return;
        }
        try {
            $this->useSavedMailServer();
            MailAccounts::ordinary(fn () => CanonicalUrl::during(fn () => Mail::to($address)->locale(SiteSettings::shopLocale())->send(new OrderMail($order, $this->event, $request))));
            $message->forceFill(['status' => 'sent', 'sent_at' => now(), 'error' => null])->save();
        } catch (Throwable $e) {
            if (! MailAccounts::hasRoom()) {
                $this->full($message); // another e-mail took the last place

                return;
            }
            // The address may be inside the mail server's answer: keep it out of the log.
            $error = mb_substr(str_ireplace($address, '(customer)', MailAccounts::reason($e->getMessage())), 0, 300);
            $message->forceFill(['status' => 'failed', 'error' => $error])->save();
            Log::warning('Order e-mail not sent', ['order' => $order->order_number, 'event' => $this->event, 'error' => $error]);
            if ($this->attempts() < $this->tries) {
                $this->release($this->backoff()[min($this->attempts() - 1, 2)]);
            }
        }
    }

    /** Every account is full: wait for the next free place (ecom:send-waiting), or leave it, as the owner chose. */
    private function full(EmailMessage $message): void
    {
        $message->forceFill(['status' => SendingLimits::mail()->waits() ? 'waiting' : 'limited', 'error' => MailAccounts::FULL])->save();
    }

    /** The row that allows sending, or null: already sent (or being sent), or a daily limit is reached. */
    private function claim(Order $order, string $address): ?EmailMessage
    {
        $key = 'order.'.$order->id.'.'.$this->event.($this->requestId ? '.'.$this->requestId.'.'.$this->answer : '');
        $existing = EmailMessage::query()->where('dedupe_key', $key)->first();
        if ($existing) {
            // Only one worker wins this update.
            $won = EmailMessage::query()->whereKey($existing->id)->whereIn('status', ['failed', 'waiting'])
                ->update(['status' => 'sending', 'attempts' => $existing->attempts + 1, 'updated_at' => now()]);

            return $won === 1 ? $existing->refresh() : null;
        }
        if ($this->event === 'order_placed' && $order->created_by === null && OrderEmails::placedTodayTo($address) >= OrderEmails::PLACED_PER_ADDRESS_DAY) {
            return null;
        }
        // Asking for reviews may use half of the day's e-mails: news about an order goes first.
        if ($this->event === 'review_request' && EmailMessage::query()->where('created_at', '>=', now()->startOfDay())->count() * 2 >= OrderEmails::dailyLimit()) {
            return null;
        }
        if (OrderEmails::dailyLimitReached()) {
            Log::warning('Daily e-mail limit reached: an order e-mail was not sent.', ['order' => $order->order_number, 'limit' => OrderEmails::dailyLimit()]);

            return null;
        }
        $now = now();
        $won = EmailMessage::query()->insertOrIgnore([
            'order_id' => $order->id, 'event' => $this->event, 'dedupe_key' => $key, 'address_hash' => OrderEmails::addressHash($address),
            'status' => 'sending', 'attempts' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return $won === 1 ? EmailMessage::query()->where('dedupe_key', $key)->first() : null;
    }

    /** A background worker runs for hours: use the mail server as it is saved now, not as it was when it started. */
    private function useSavedMailServer(): void
    {
        SiteSettings::apply(app());
        MailAccounts::purge();
    }
}
