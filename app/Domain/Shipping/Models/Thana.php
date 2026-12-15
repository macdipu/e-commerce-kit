<?php

namespace App\Domain\Shipping\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Upazila or city police-station area.
 *
 * @property int $id
 * @property int $district_id
 * @property string $name
 * @property string|null $name_bn
 * @property bool $is_metro
 * @property int|null $delivery_zone_id
 * @property bool $is_active
 */
class Thana extends Model
{
    public $timestamps = false;

    protected $fillable = ['district_id', 'name', 'name_bn', 'is_metro', 'delivery_zone_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_metro' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<District, $this> */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /** @return BelongsTo<DeliveryZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'delivery_zone_id');
    }

    public function label(): string
    {
        return app()->getLocale() === 'bn' && $this->name_bn ? $this->name_bn : $this->name;
    }
}
