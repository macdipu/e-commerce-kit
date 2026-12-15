<?php

namespace App\Domain\Fraud\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Saved delivery record of a phone number at one courier. Shown instead of asking the courier
 * again for 10 days, then deleted by hellosquare:prune (D-046).
 *
 * @property int $id
 * @property string $phone
 * @property string $provider
 * @property int|null $total
 * @property int|null $delivered
 * @property int|null $cancelled
 * @property int|null $success_ratio_bp 0..10000 (delivered share)
 * @property int|null $fraud_reports
 * @property array<string, mixed>|null $raw
 * @property Carbon $fetched_at
 */
class CourierHistory extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['raw' => 'array', 'fetched_at' => 'datetime'];
    }
}
