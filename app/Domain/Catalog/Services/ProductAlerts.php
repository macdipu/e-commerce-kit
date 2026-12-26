<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAlert;
use App\Domain\Customers\Models\Customer;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Messaging\Jobs\SendOrderSms;
use App\Domain\Messaging\SendingLimits;
use App\Domain\Messaging\SmsService;
use App\Domain\Messaging\SmsTemplates;
use App\Domain\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;
use Throwable;

/**
 * "Tell me when it is back" and the pre-order waitlist. When a product can be ordered again (stock
 * came back, or pre-order opened) everyone who asked gets one SMS, then their sign-up is done.
 */
class ProductAlerts
{
    /** Sign-ups still waiting that one mobile number may have. */
    public const MAX_PER_PHONE = 5;

    /** Sign-ups still waiting that one product may have. */
    public const MAX_PER_PRODUCT = 500;

    /** Sign-ups from one internet connection in 24 hours. */
    public const MAX_PER_IP_DAY = 20;

    public function __construct(private SmsService $sms) {}

    /** Count one sign-up for this connection; false when it is over the daily limit. */
    public static function allowSignUpFrom(?string $ip): bool
    {
        if ($ip === null || $ip === '') {
            return true;
        }

        return RateLimiter::hit('product-alert-day:'.$ip, 86400) <= self::MAX_PER_IP_DAY;
    }

    /** @throws InvalidArgumentException when the mobile number is not valid */
    public function subscribe(Product $product, string $phone, string $kind, ?string $name = null, ?Customer $customer = null, ?LandingPage $page = null): ProductAlert
    {
        $phone = Phone::normalize($phone) ?? throw new InvalidArgumentException(__('Please enter a valid mobile number, e.g. 01XXXXXXXXX.'));
        abort_unless(in_array($kind, [ProductAlert::BACK_IN_STOCK, ProductAlert::WAITLIST], true), 422);

        $alert = ProductAlert::query()->where('product_id', $product->id)->where('phone', $phone)->whereNull('notified_at')->first();
        if ($alert === null) {
            // A new sign-up. Nobody checks that the number belongs to the visitor, so keep the lists small:
            // a few waiting sign-ups per number, and a ceiling per product.
            if (ProductAlert::query()->where('phone', $phone)->whereNull('notified_at')->count() >= self::MAX_PER_PHONE) {
                throw new InvalidArgumentException(__('This number is already waiting for several products. We will send an SMS when they are ready.'));
            }
            if (ProductAlert::query()->where('product_id', $product->id)->whereNull('notified_at')->count() >= self::MAX_PER_PRODUCT) {
                throw new InvalidArgumentException(__('The waiting list for this product is full for now. Please check again soon.'));
            }
            $alert = new ProductAlert(['product_id' => $product->id, 'phone' => $phone]);
        }
        $alert->fill([
            'kind' => $kind,
            'name' => $name !== null && trim($name) !== '' ? mb_substr(trim($name), 0, 120) : $alert->name,
            'customer_id' => $customer->id ?? $alert->customer_id,
            'landing_page_id' => $page->id ?? $alert->landing_page_id,
        ])->save();

        return $alert;
    }

    /** The product can be ordered now (so waiting people should hear about it). */
    public function isReady(Product $product): bool
    {
        return ! $product->trashed() && $product->isVisible() && ! $product->isWaitlist()
            && ($product->isPreorder() || $product->inStock());
    }

    /** A landing page opened its pre-order: tell the people who joined its waitlist. */
    public function notifyLanding(LandingPage $page): int
    {
        if (! $page->isLive() || $page->setting('preorder_mode') !== Product::PREORDER_OPEN
            || ! $this->sms->isAvailable() || ! SmsTemplates::isEnabled('preorder_open')) {
            return 0;
        }

        return $this->send(
            ProductAlert::query()->where('landing_page_id', $page->id)->whereNull('notified_at'),
            SmsTemplates::renderProduct('preorder_open', $page->title, $page->url()),
            'preorder_open',
        );
    }

    /** Send the SMS to everyone waiting, if the product is ready. Returns how many were told. */
    public function notify(Product $product): int
    {
        $product->loadMissing(['variants' => fn ($q) => $q->where('is_active', true), 'bundleItems.component', 'bundleItems.componentVariant']);
        if (! $this->isReady($product) || ! $this->sms->isAvailable()) {
            return 0;
        }
        $event = $product->isPreorder() ? 'preorder_open' : 'back_in_stock';
        if (! SmsTemplates::isEnabled($event)) {
            return 0;
        }

        return $this->send(
            ProductAlert::query()->where('product_id', $product->id)->whereNull('notified_at'),
            SmsTemplates::renderProduct($event, $product->name, $product->url()),
            $event,
        );
    }

    /** @param Builder<ProductAlert> $query */
    private function send($query, string $body, string $event): int
    {
        $told = 0;
        // The shop-wide daily SMS limit also applies here (same one as order messages).
        $room = SendOrderSms::dailyRoom();
        $toldPhones = [];
        $query->orderBy('id')
            ->chunkById(100, function ($alerts) use ($body, $event, &$told, &$room, &$toldPhones) {
                foreach ($alerts as $alert) {
                    if (isset($toldPhones[$alert->phone])) {
                        // Same number signed up more than once (several products of one page): one SMS is enough.
                        $alert->forceFill(['notified_at' => now()])->save();

                        continue;
                    }
                    // The providers' own limits are full: these people stay on the list too, unless messages wait for room.
                    if (! SendingLimits::sms()->waits() && ! $this->sms->hasRoom($body)) {
                        return false;
                    }
                    if ($room <= 0) {
                        // Limit reached: stop here. The rest stay waiting and are told on the next run.
                        SendOrderSms::warnDailyLimit();

                        return false;
                    }
                    try {
                        $message = $this->sms->send($alert->phone, $body, $event, 'alert:'.$alert->id);
                        if ($message?->status === 'limited') {
                            $message->delete(); // the last place was just taken: ask again next time

                            return false;
                        }
                    } catch (Throwable $e) {
                        Log::warning('Product alert SMS failed', ['alert' => $alert->id, 'error' => $e->getMessage()]);

                        continue;
                    }
                    $room--;
                    $toldPhones[$alert->phone] = true;
                    $alert->forceFill(['notified_at' => now()])->save();
                    $told++;
                }
            });

        return $told;
    }
}
