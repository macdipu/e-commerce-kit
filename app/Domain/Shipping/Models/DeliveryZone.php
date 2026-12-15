<?php

namespace App\Domain\Shipping\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A delivery price group, e.g. "Inside Dhaka" ৳70, "Outside Dhaka" ৳130.
 *
 * @property int $id
 * @property string $name
 * @property string|null $name_bn
 * @property int $charge
 * @property int|null $free_delivery_over
 * @property string|null $estimated_days
 * @property bool $is_default
 * @property int $position
 */
class DeliveryZone extends Model
{
    protected $fillable = ['name', 'name_bn', 'charge', 'free_delivery_over', 'estimated_days', 'is_default', 'position'];

    protected function casts(): array
    {
        return ['charge' => 'integer', 'free_delivery_over' => 'integer', 'is_default' => 'boolean', 'position' => 'integer'];
    }

    /** @return HasMany<District, $this> */
    public function districts(): HasMany
    {
        return $this->hasMany(District::class);
    }

    public function label(): string
    {
        return app()->getLocale() === 'bn' && $this->name_bn ? $this->name_bn : $this->name;
    }
}
