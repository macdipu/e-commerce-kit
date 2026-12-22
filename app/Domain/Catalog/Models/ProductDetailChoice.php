<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One answer of a "choice" detail, e.g. "3–5 years".
 *
 * @property int $id
 * @property int $product_detail_id
 * @property string $label
 * @property int $position
 */
class ProductDetailChoice extends Model
{
    protected $fillable = ['product_detail_id', 'label', 'position'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
