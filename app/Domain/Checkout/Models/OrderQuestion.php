<?php

namespace App\Domain\Checkout\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A question the shop owner asks: once per order at checkout ("Delivery time?")
 * or on a product ("Name to print"). See OrderQuestions for how answers are checked.
 *
 * @property int $id
 * @property string $place
 * @property string $label
 * @property string|null $help
 * @property string $kind
 * @property list<string>|null $choices
 * @property bool $is_required
 * @property bool $is_active
 * @property bool $for_all
 * @property list<int>|null $category_ids
 * @property list<int>|null $product_ids
 * @property int $position
 */
class OrderQuestion extends Model
{
    public const PLACES = ['order' => 'At checkout, once per order', 'product' => 'On the product page, for each item'];

    public const KINDS = ['text' => 'Short text', 'long' => 'Long text', 'choice' => 'Choose from a list', 'yesno' => 'Yes or no', 'date' => 'Date'];

    /** Keeps the checkout short and the orders readable. */
    public const MAX = 30;

    public const MAX_CHOICES = 40;

    protected $fillable = ['place', 'label', 'help', 'kind', 'choices', 'is_required', 'is_active', 'for_all', 'category_ids', 'product_ids', 'position'];

    protected function casts(): array
    {
        return [
            'choices' => 'array', 'category_ids' => 'array', 'product_ids' => 'array', 'position' => 'integer',
            'is_required' => 'boolean', 'is_active' => 'boolean', 'for_all' => 'boolean',
        ];
    }

    /** @param Builder<OrderQuestion> $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }
}
