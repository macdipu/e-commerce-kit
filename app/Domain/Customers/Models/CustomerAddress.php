<?php

namespace App\Domain\Customers\Models;

use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $customer_id
 * @property string $name
 * @property string $phone
 * @property string $address
 * @property int|null $district_id
 * @property int|null $thana_id
 * @property bool $is_default
 */
class CustomerAddress extends Model
{
    protected $fillable = ['customer_id', 'name', 'phone', 'address', 'district_id', 'thana_id', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    /** @return BelongsTo<District, $this> */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /** @return BelongsTo<Thana, $this> */
    public function thana(): BelongsTo
    {
        return $this->belongsTo(Thana::class);
    }
}
