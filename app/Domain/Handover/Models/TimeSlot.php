<?php

namespace App\Domain\Handover\Models;

use App\Domain\Support\Clock;
use Illuminate\Database\Eloquent\Model;

/**
 * A time of the day customers can choose, on some days of the week.
 *
 * @property int $id
 * @property list<int> $days 0 = Sunday … 6 = Saturday
 * @property string $starts "16:00"
 * @property string $ends
 * @property string $for delivery | pickup | both
 * @property int|null $max_orders null = no limit
 */
class TimeSlot extends Model
{
    public const FOR = ['both' => 'Delivery and pickup', 'delivery' => 'Delivery only', 'pickup' => 'Pickup only'];

    protected $fillable = ['days', 'starts', 'ends', 'for', 'max_orders'];

    protected function casts(): array
    {
        return ['days' => 'array', 'max_orders' => 'integer'];
    }

    public function label(): string
    {
        return Clock::range($this->starts, $this->ends);
    }
}
