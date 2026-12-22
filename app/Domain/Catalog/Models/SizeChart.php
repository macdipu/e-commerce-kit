<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * A table of sizes made by the owner ("Size, Chest, Length"), opened from the product page.
 *
 * @property int $id
 * @property string $name
 * @property list<string> $columns
 * @property list<list<string>> $rows
 * @property string|null $note
 */
class SizeChart extends Model
{
    public const MAX_COLUMNS = 8;

    public const MAX_ROWS = 30;

    protected $fillable = ['name', 'columns', 'rows', 'note'];

    protected function casts(): array
    {
        return ['columns' => 'array', 'rows' => 'array'];
    }

    /** The product's own chart, else the chart of its category, else the chart of the main category above it. */
    public static function forProduct(Product $product): ?self
    {
        if ($product->size_chart_id) {
            return self::query()->find($product->size_chart_id);
        }

        return self::query()->select('size_charts.*')
            ->joinSub(
                DB::table('category_product AS cp')->join('categories AS c', 'c.id', '=', 'cp.category_id')
                    ->leftJoin('categories AS p', 'p.id', '=', 'c.parent_id')
                    ->where('cp.product_id', $product->id)
                    ->selectRaw('COALESCE(c.size_chart_id, p.size_chart_id) AS chart_id, CASE WHEN c.size_chart_id IS NULL THEN 1 ELSE 0 END AS inherited, c.id AS category_id'),
                'pick', 'pick.chart_id', '=', 'size_charts.id')
            ->orderBy('pick.inherited')->orderBy('pick.category_id')->first();
    }
}
