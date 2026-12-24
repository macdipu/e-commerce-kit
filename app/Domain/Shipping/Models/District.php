<?php

namespace App\Domain\Shipping\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $division_id
 * @property string $name
 * @property string|null $name_bn
 * @property int|null $delivery_zone_id
 * @property bool $is_active
 */
class District extends Model
{
    public $timestamps = false;

    protected $fillable = ['division_id', 'name', 'name_bn', 'delivery_zone_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** Does this shop use a list of districts? Without one (any country but Bangladesh), nobody is asked for a district. */
    public static function inUse(): bool
    {
        return once(fn (): bool => self::query()->where('is_active', true)->exists());
    }

    /** @return BelongsTo<DeliveryZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'delivery_zone_id');
    }

    /** @return HasMany<Thana, $this> */
    public function thanas(): HasMany
    {
        return $this->hasMany(Thana::class);
    }

    public function label(): string
    {
        return app()->getLocale() === 'bn' && $this->name_bn ? $this->name_bn : $this->name;
    }
}
