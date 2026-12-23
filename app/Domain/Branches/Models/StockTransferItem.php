<?php

namespace App\Domain\Branches\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $stock_transfer_id
 * @property int|null $product_id
 * @property int|null $product_variant_id
 * @property string $name
 * @property int $quantity
 */
class StockTransferItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_id', 'product_variant_id', 'name', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }
}
