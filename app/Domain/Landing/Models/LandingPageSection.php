<?php

namespace App\Domain\Landing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $landing_page_id
 * @property string $type
 * @property array<string, mixed>|null $data
 * @property int $position
 * @property bool $is_visible
 */
class LandingPageSection extends Model
{
    protected $fillable = ['landing_page_id', 'type', 'data', 'position', 'is_visible'];

    protected function casts(): array
    {
        return ['data' => 'array', 'is_visible' => 'boolean', 'position' => 'integer'];
    }

    /** @return BelongsTo<LandingPage, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(LandingPage::class, 'landing_page_id');
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->data, $key, $default);
    }
}
