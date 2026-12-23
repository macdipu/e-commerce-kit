<?php

namespace App\Domain\Bookings\Models;

use App\Domain\Support\Clock;
use Illuminate\Database\Eloquent\Model;

/**
 * A time a service can be booked, on some days of the week.
 *
 * @property int $id
 * @property int $product_id
 * @property list<int> $days 0 = Sunday … 6 = Saturday
 * @property string $starts "16:00"
 * @property string $ends
 * @property int $places
 */
class BookingTime extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['days' => 'array', 'places' => 'integer'];
    }

    public function label(): string
    {
        return Clock::range($this->starts, $this->ends);
    }
}
