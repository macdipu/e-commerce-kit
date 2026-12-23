<?php

namespace App\Domain\Returns;

use App\Domain\Access\AuditLogger;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Handover\Handover;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Orders\ReturnedUnits;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Returns\Events\CustomerRequestAnswered;
use App\Domain\Returns\Models\CustomerRequest;
use App\Domain\Returns\Models\CustomerRequestItem;
use App\Domain\Shipping\Models\Shipment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;

/**
 * What a customer may ask for on the order tracking page, and the shop's answer.
 *  - cancel: at once while the shop has not confirmed the order; afterwards, until it is sent, the shop is asked,
 *  - return / exchange: within the shop's return window after delivery; always asked.
 * Settings: orders.customer_cancel (on), orders.customer_returns (off), orders.return_days (7).
 */
class CustomerRequests
{
    public const RETURN_DAYS = 7;

    public const MAX_PHOTOS = 3;

    /** Saved in English for staff; the shop page shows them translated (reasons()). */
    public const REASONS = [
        'cancel' => ['Ordered by mistake', 'Want to change the order', 'Delivery takes too long', 'Found it elsewhere', 'Other'],
        'return' => ['Damaged or broken', 'Wrong item', 'Not as described', 'Wrong size or colour', 'Changed my mind', 'Other'],
        'exchange' => ['Damaged or broken', 'Wrong item', 'Not as described', 'Wrong size or colour', 'Changed my mind', 'Other'],
    ];

    private const ASK_TO_CANCEL = [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::ReadyToShip];

    public function __construct(private OrderStatusService $statuses, private ImageProcessor $images, private AuditLogger $audit) {}

    /** @return array<string, string> saved reason => text for the customer */
    public static function reasons(string $type): array
    {
        $texts = [
            'Ordered by mistake' => __('Ordered by mistake'), 'Want to change the order' => __('Want to change the order'),
            'Delivery takes too long' => __('Delivery takes too long'), 'Found it elsewhere' => __('Found it elsewhere'),
            'Damaged or broken' => __('Damaged or broken'), 'Wrong item' => __('Wrong item'), 'Not as described' => __('Not as described'),
            'Wrong size or colour' => __('Wrong size or colour'), 'Changed my mind' => __('Changed my mind'), 'Other' => __('Other'),
        ];

        return array_intersect_key($texts, array_flip(self::REASONS[$type] ?? []));
    }

    public static function returnDays(): int
    {
        return max(1, min(365, (int) settings('orders.return_days', self::RETURN_DAYS)));
    }

    /** "now": the customer can cancel at once; "ask": the shop decides; null: not possible. */
    public function cancelMode(Order $order): ?string
    {
        if ($order->isCounterSale() || ! settings('orders.customer_cancel', true) || $this->hasOpen($order, ['cancel'])) {
            return null;
        }
        if ($order->status->needsConfirmation()) {
            return app(OrderSync::class)->manages($order) || $this->hasParcel($order) ? 'ask' : 'now';
        }

        return in_array($order->status, self::ASK_TO_CANCEL, true) ? 'ask' : null;
    }

    /** Last moment to ask for a return or exchange; null when it is not possible (any more). */
    public function returnableUntil(Order $order): ?CarbonImmutable
    {
        if (! settings('orders.customer_returns', false) || $order->handover === Handover::ONLINE || ! ReturnedGoods::possible($order) || $this->hasOpen($order, ['return', 'exchange'])) {
            return null;
        }
        $delivered = $order->status === OrderStatus::Delivered && $order->delivered_at ? $order->delivered_at
            : OrderStatusHistory::query()->where('order_id', $order->id)->where('to_status', $order->status)->latest('id')->first()?->created_at;
        $until = $delivered ? CarbonImmutable::instance($delivered)->addDays(self::returnDays())->endOfDay() : null;

        return $until?->isFuture() && array_sum(ReturnedUnits::left($order)) > 0 ? $until : null;
    }

    /**
     * Cancel the order, or ask the shop to.
     *
     * @return bool true when it is cancelled, false when the shop was asked
     *
     * @throws ReturnException
     */
    public function cancel(Order $order, string $reason, ?string $details, ?string $ip): bool
    {
        $this->checkReason('cancel', $reason);
        $this->limit($order, $ip);

        return DB::transaction(function () use ($order, $reason, $details) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            // Looked at again under the lock: the shop may have confirmed or sent it a moment ago.
            $mode = $this->cancelMode($locked) ?? throw new ReturnException(__('This order can no longer be cancelled here. Please call us.'));
            $details = $this->text($details);
            if ($mode === 'now') {
                $this->statuses->transition($locked, OrderStatus::Cancelled, null, trim('Cancelled by the customer: '.$reason.'. '.$details));

                return true;
            }
            $this->save($locked, 'cancel', $reason, $details);

            return false;
        }, attempts: 3);
    }

    /**
     * Ask to send items back, for money (return) or for something else (exchange).
     *
     * @param  array<int|string, int|string>  $units  order item id => units
     * @param  list<UploadedFile>  $photos
     *
     * @throws ReturnException
     */
    public function askReturn(Order $order, string $type, array $units, string $reason, ?string $details, array $photos, ?string $ip): CustomerRequest
    {
        if (! in_array($type, ['return', 'exchange'], true)) {
            throw new ReturnException(__('Choose return or exchange.'));
        }
        $this->checkReason($type, $reason);
        $units = collect($units)->mapWithKeys(fn ($n, $id) => [(int) $id => max(0, (int) $n)])->filter()->all();
        if ($units === []) {
            throw new ReturnException(__('Choose the items you want to send back.'));
        }
        $this->checkReturn($order->loadMissing('items'), $units);
        $this->limit($order, $ip);

        $stored = [];
        foreach (array_slice($photos, 0, self::MAX_PHOTOS) as $photo) {
            $sizes = $this->images->store($photo, 'requests', ['thumb' => 200, 'large' => 1400], 78)['sizes'];
            $stored[] = ['thumb' => $sizes['thumb'], 'large' => $sizes['large']];
        }

        return DB::transaction(function () use ($order, $type, $units, $reason, $details, $stored) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->with('items')->firstOrFail();
            $this->checkReturn($locked, $units);
            $request = $this->save($locked, $type, $reason, $this->text($details), $stored);
            foreach ($units as $id => $n) {
                (new CustomerRequestItem)->forceFill(['customer_request_id' => $request->id, 'order_item_id' => $id, 'quantity' => $n])->save();
            }

            return $request;
        }, attempts: 3);
    }

    /** The customer changed their mind before the shop answered. */
    public function withdraw(CustomerRequest $request): void
    {
        CustomerRequest::query()->whereKey($request->id)->where('status', 'waiting')->update(['status' => 'withdrawn', 'updated_at' => now()]);
    }

    /**
     * Yes. A cancel request cancels the order; a return or exchange now waits for the goods (ReturnedGoods).
     *
     * @throws ReturnException
     */
    public function approve(CustomerRequest $request, ?string $reply, User $by): CustomerRequest
    {
        try {
            return DB::transaction(function () use ($request, $reply, $by) {
                [$order, $locked] = $this->lockWaiting($request);
                if ($locked->type === 'cancel') {
                    if ($this->hasParcel($order)) {
                        throw new ReturnException('The parcel is booked with a courier. Cancel the parcel first, then the order.');
                    }
                    if (! $order->status->canTransitionTo(OrderStatus::Cancelled) || $order->shipped_at !== null) {
                        throw new ReturnException('This order is '.mb_strtolower($order->status->label()).': it can no longer be cancelled.');
                    }
                    $this->answer($locked, 'done', $reply, $by);
                    $this->statuses->transition($order, OrderStatus::Cancelled, $by, trim('Asked by the customer: '.$locked->reason.'. '.$locked->details));

                    return $locked;
                }

                return $this->answer($locked, 'approved', $reply, $by);
            }, attempts: 3);
        } catch (InvalidArgumentException $e) {
            throw new ReturnException($e->getMessage());
        }
    }

    /**
     * No. Also for an accepted return whose goods never came. The customer reads why.
     *
     * @throws ReturnException
     */
    public function refuse(CustomerRequest $request, string $reply, User $by): CustomerRequest
    {
        if (trim($reply) === '') {
            throw new ReturnException('Write why, so the customer understands.');
        }

        return DB::transaction(function () use ($request, $reply, $by) {
            [, $locked] = $this->lockWaiting($request, CustomerRequest::OPEN);

            return $this->answer($locked, 'refused', $reply, $by);
        }, attempts: 3);
    }

    /**
     * @param  list<string>  $statuses
     * @return array{0: Order, 1: CustomerRequest} order first, as everywhere, so two people never wait for each other
     */
    private function lockWaiting(CustomerRequest $request, array $statuses = ['waiting']): array
    {
        $order = Order::query()->whereKey($request->order_id)->lockForUpdate()->firstOrFail();
        $locked = CustomerRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
        if (! in_array($locked->status, $statuses, true)) {
            throw new ReturnException('This request was already answered: '.mb_strtolower($locked->statusLabel()).'.');
        }

        return [$order, $locked];
    }

    private function answer(CustomerRequest $request, string $status, ?string $reply, User $by): CustomerRequest
    {
        $old = $request->status;
        $request->forceFill(['status' => $status, 'reply' => $this->text($reply, 500), 'decided_by' => $by->id, 'decided_at' => now()])->save();
        $this->audit->log('customer_request.answered', $request, ['status' => $old], ['status' => $status, 'type' => $request->type, 'order_id' => $request->order_id]);
        CustomerRequestAnswered::dispatch($request);

        return $request;
    }

    /** @param list<array{thumb: string, large: string}> $photos */
    private function save(Order $order, string $type, string $reason, ?string $details, array $photos = []): CustomerRequest
    {
        $request = (new CustomerRequest)->forceFill([
            'order_id' => $order->id, 'type' => $type, 'status' => 'waiting', 'reason' => $reason, 'details' => $details, 'photos' => $photos ?: null,
        ]);
        $request->save();

        return $request;
    }

    /** @param array<int, int> $units */
    private function checkReturn(Order $order, array $units): void
    {
        if ($this->returnableUntil($order) === null) {
            throw new ReturnException(__('These items can no longer be sent back here. Please call us.'));
        }
        $left = ReturnedUnits::left($order);
        foreach ($units as $id => $n) {
            if ($n > ($left[$id] ?? 0)) {
                throw new ReturnException(__('You can send back only what you received.'));
            }
        }
    }

    private function checkReason(string $type, string $reason): void
    {
        if (! in_array($reason, self::REASONS[$type], true)) {
            throw new ReturnException(__('Choose a reason.'));
        }
    }

    private function limit(Order $order, ?string $ip): void
    {
        $keys = ['customer-request:'.$order->id => [6, 86400], 'customer-request-ip:'.$ip => [20, 3600]];
        foreach ($keys as $key => [$max, $seconds]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw new ReturnException(__('Too many tries. Please wait a few minutes and try again.'));
            }
        }
        foreach ($keys as $key => [$max, $seconds]) {
            RateLimiter::hit($key, $seconds);
        }
    }

    /** @param list<string> $types */
    private function hasOpen(Order $order, array $types): bool
    {
        return CustomerRequest::query()->where('order_id', $order->id)->whereIn('type', $types)->whereIn('status', CustomerRequest::OPEN)->exists();
    }

    private function hasParcel(Order $order): bool
    {
        return Shipment::query()->where('order_id', $order->id)->where('is_active', true)->exists();
    }

    private function text(?string $text, int $max = 1000): ?string
    {
        $text = mb_substr(trim(strip_tags((string) $text)), 0, $max);

        return $text === '' ? null : $text;
    }
}
