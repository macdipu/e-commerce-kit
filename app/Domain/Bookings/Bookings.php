<?php

namespace App\Domain\Bookings;

use App\Domain\Access\AuditLogger;
use App\Domain\Bookings\Models\BookingTime;
use App\Domain\Catalog\Models\Product;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\Support\Clock;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Services with a time. A choice is a key, "2026-12-24.3" (day and time), and travels with the other answers about
 * a product as answers['booking'], so the cart, landing pages, staff orders and AI agents all handle it. It is worked
 * out again on the server; places are counted while the product row is locked.
 */
final class Bookings
{
    /** Its id in the copy of the answers that is saved with the order. */
    public const ANSWER = 0;

    /** @return array<string, array<string, array{label: string, left: int}>> day => key => time */
    public static function choices(Product $product, bool $staff = false): array
    {
        if (! $product->isBooking()) {
            return [];
        }
        $times = BookingTime::query()->where('product_id', $product->id)->orderBy('starts')->orderBy('id')->get();
        $taken = self::holding()->whereIn('booking_time_id', $times->modelKeys())->where('booked_from', '>=', now()->startOfDay())
            ->toBase()->selectRaw('booking_time_id, booked_from, sum(quantity) as n')->groupBy('booking_time_id', 'booked_from')->get()
            ->mapWithKeys(fn (object $r) => [$r->booking_time_id.' '.$r->booked_from => (int) $r->n]);
        $out = [];
        for ($i = 0; $i <= $product->booking_days; $i++) {
            $day = CarbonImmutable::today()->addDays($i);
            foreach ($times as $time) {
                $from = $day->setTimeFromTimeString($time->starts);
                if (in_array($day->dayOfWeek, $time->days, true) && $from >= self::earliest($product, $staff)) {
                    $out[Clock::day($day)][$day->toDateString().'.'.$time->id] = ['label' => $time->label(), 'left' => max(0, $time->places - ($taken[$time->id.' '.$from->toDateTimeString()] ?? 0))];
                }
            }
        }

        return $out;
    }

    /**
     * @return array{booking_time_id: int, booked_from: CarbonImmutable, booked_until: CarbonImmutable, left: int, text: string}|null null: this time cannot be booked (any more)
     */
    public static function find(Product $product, mixed $key, bool $staff = false, ?OrderItem $except = null): ?array
    {
        if (! $product->isBooking() || ! is_string($key) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})\.(\d{1,9})$/', $key, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        $time = BookingTime::query()->where('product_id', $product->id)->find((int) $m[4]);
        $day = CarbonImmutable::parse("$m[1]-$m[2]-$m[3]");
        if (! $time || ! in_array($day->dayOfWeek, $time->days, true) || $day > CarbonImmutable::today()->addDays($product->booking_days)) {
            return null;
        }
        $from = $day->setTimeFromTimeString($time->starts);
        if ($from < self::earliest($product, $staff)) {
            return null;
        }
        $taken = (int) self::holding()->where('booking_time_id', $time->id)->where('booked_from', $from)->when($except, fn ($q) => $q->whereKeyNot($except?->id))->sum('quantity');

        return ['booking_time_id' => $time->id, 'booked_from' => $from, 'booked_until' => $day->setTimeFromTimeString($time->ends), 'left' => max(0, $time->places - $taken), 'text' => Clock::day($day).' '.$day->format('j/n').', '.$time->label()];
    }

    /** @return array{id: int, question: string, answer: string} */
    public static function answer(string $text): array
    {
        return ['id' => self::ANSWER, 'question' => __('Time'), 'answer' => $text];
    }

    /**
     * Give a booking another time, or its first one.
     *
     * @throws InvalidArgumentException with a text for staff
     */
    public function move(OrderItem $item, string $key, User $by): void
    {
        DB::transaction(function () use ($item, $key, $by) {
            $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->first();
            $item = OrderItem::query()->with('order')->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $new = $product ? self::find($product, $key, staff: true, except: $item) : null;
            if (! $new) {
                throw new InvalidArgumentException('This time cannot be booked. Choose another one.');
            }
            if ($new['left'] < $item->quantity) {
                throw new InvalidArgumentException($new['left'] < 1 ? 'This time is full.' : 'Only '.$new['left'].' places are left at this time.');
            }
            $old = $item->booked_from ? collect($item->answers)->firstWhere('id', self::ANSWER)['answer'] ?? null : null;
            $item->forceFill(['booking_time_id' => $new['booking_time_id'], 'booked_from' => $new['booked_from'], 'booked_until' => $new['booked_until'],
                'answers' => [self::answer($new['text']), ...array_values(array_filter($item->answers ?? [], fn (array $a) => $a['id'] !== self::ANSWER))]])->save();
            (new OrderStatusHistory)->forceFill(['order_id' => $item->order_id, 'from_status' => $item->order->status, 'to_status' => $item->order->status, 'user_id' => $by->id,
                'note' => $item->name.': time '.($old ? 'changed from '.$old.' to ' : 'set to ').$new['text']])->save();
            app(AuditLogger::class)->log('booking.moved', $item->order, ['time' => $old], ['time' => $new['text'], 'item' => $item->name]);
        }, attempts: 3);
    }

    /** Staff may still book a time that starts soon. */
    private static function earliest(Product $product, bool $staff): CarbonImmutable
    {
        return $staff ? CarbonImmutable::now() : CarbonImmutable::now()->addHours($product->booking_notice);
    }

    /** Cancelled and returned orders give their places back. @return Builder<OrderItem> */
    private static function holding(): Builder
    {
        return OrderItem::query()->whereHas('order', fn ($q) => $q->whereNotIn('status', [...Order::NEVER_SENT, 'returned']));
    }
}
