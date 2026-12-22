<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\DetailKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A product's answer to a detail. A choice detail may have several rows (a toy for "3–5" and "6–8").
 *
 * @property int $id
 * @property int $product_id
 * @property int $product_detail_id
 * @property int|null $product_detail_choice_id
 * @property string|null $number_value
 * @property string|null $text_value
 * @property Carbon|null $date_value
 * @property array{columns: list<string>, rows: list<list<string>>, note?: string|null}|null $table_value the product's own table
 */
class ProductDetailValue extends Model
{
    protected $fillable = ['product_id', 'product_detail_id', 'product_detail_choice_id', 'number_value', 'text_value', 'date_value', 'table_value'];

    protected function casts(): array
    {
        return ['date_value' => 'date', 'table_value' => 'json:unicode'];
    }

    /** @return BelongsTo<ProductDetail, $this> */
    public function detail(): BelongsTo
    {
        return $this->belongsTo(ProductDetail::class, 'product_detail_id');
    }

    /** @return BelongsTo<ProductDetailChoice, $this> */
    public function choice(): BelongsTo
    {
        return $this->belongsTo(ProductDetailChoice::class, 'product_detail_choice_id');
    }

    /** "8.500" as stored → "8.5" as people write it. */
    public static function plainNumber(int|float|string|null $value): string
    {
        $value = (string) $value;

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    public function display(ProductDetail $detail): string
    {
        return match ($detail->kind) {
            DetailKind::Choice => (string) $this->choice?->label,
            DetailKind::Number => trim(self::plainNumber($this->number_value).' '.$detail->unit),
            DetailKind::YesNo => (float) $this->number_value > 0 ? __('Yes') : __('No'),
            DetailKind::Date => (string) $this->date_value?->locale(app()->getLocale())->translatedFormat('j M Y'),
            DetailKind::Text => (string) $this->text_value,
            DetailKind::Table => '', // shown as its own table (Product::specTables)
        };
    }
}
