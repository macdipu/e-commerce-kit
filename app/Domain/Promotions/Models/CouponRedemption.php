<?php

namespace App\Domain\Promotions\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $coupon_id
 * @property int $order_id
 * @property string $phone
 * @property int $discount_amount
 */
class CouponRedemption extends Model
{
    protected $guarded = ['*'];
}
