<?php

namespace App\Domain\Promotions;

use App\Domain\Orders\Models\Order;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\Models\CouponRedemption;

/**
 * Gives a coupon back when its order will never be sent, and takes it again when that
 * order is re-opened. A returned order keeps its coupon: it was really used.
 * Must be called inside a DB transaction.
 */
class CouponUsage
{
    public function release(Order $order): void
    {
        foreach (CouponRedemption::query()->where('order_id', $order->id)->get() as $redemption) {
            $coupon = Coupon::query()->whereKey($redemption->coupon_id)->lockForUpdate()->first();
            $redemption->delete();
            $coupon?->forceFill(['used_count' => max(0, $coupon->used_count - 1)])->save();
        }
    }

    /**
     * The order keeps the discount it was placed with, so the use is counted even when
     * the coupon has reached its limit in the meantime.
     */
    public function retake(Order $order): void
    {
        $applied = collect($order->applied_discounts ?? [])->whereNotNull('coupon_id');
        foreach ($applied->groupBy('coupon_id') as $couponId => $discounts) {
            $coupon = Coupon::query()->whereKey($couponId)->lockForUpdate()->first();
            if (! $coupon || CouponRedemption::query()->where('coupon_id', $coupon->id)->where('order_id', $order->id)->exists()) {
                continue;
            }
            (new CouponRedemption)->forceFill([
                'coupon_id' => $coupon->id,
                'order_id' => $order->id,
                'phone' => $order->shipping_phone,
                'discount_amount' => (int) $discounts->sum('amount'),
            ])->save();
            $coupon->forceFill(['used_count' => $coupon->used_count + 1])->save();
        }
    }
}
