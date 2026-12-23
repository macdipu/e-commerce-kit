<?php

namespace App\Domain\Branches\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Units of a product or variation in a branch that is not the main one. Written by InventoryService only.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $product_id
 * @property int|null $product_variant_id
 * @property int $stock
 */
class BranchStock extends Model
{
    protected $table = 'branch_stock';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['stock' => 'integer'];
    }
}
