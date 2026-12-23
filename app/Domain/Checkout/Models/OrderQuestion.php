<?php

namespace App\Domain\Checkout\Models;

use App\Domain\Support\Money;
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
 * @property array<string, int>|null $prices choice => poisha added to the price of each unit (product questions only)
 * @property int|null $max_choices kind "multi": at most this many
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

    public const KINDS = ['text' => 'Short text', 'long' => 'Long text', 'choice' => 'Choose from a list', 'multi' => 'Choose several (add-ons)', 'yesno' => 'Yes or no', 'date' => 'Date'];

    /** All of them are read on every product page. */
    public const MAX = 100;

    /** Kinds with a list of choices. */
    public const LISTS = ['choice', 'multi'];

    public const MAX_CHOICES = 40;

    protected $fillable = ['place', 'label', 'help', 'kind', 'choices', 'prices', 'max_choices', 'is_required', 'is_active', 'for_all', 'category_ids', 'product_ids', 'position'];

    protected function casts(): array
    {
        return [
            'choices' => 'array', 'prices' => 'array', 'max_choices' => 'integer', 'category_ids' => 'array', 'product_ids' => 'array', 'position' => 'integer',
            'is_required' => 'boolean', 'is_active' => 'boolean', 'for_all' => 'boolean',
        ];
    }

    /** What this choice adds to the price of one unit (poisha). */
    public function priceOf(string $choice): int
    {
        return $this->place === 'product' && in_array($this->kind, self::LISTS, true) ? max(0, (int) ($this->prices[$choice] ?? 0)) : 0;
    }

    /** "Extra cheese (+৳50)" */
    public function withPrice(string $choice): string
    {
        return $choice.(($price = $this->priceOf($choice)) > 0 ? ' (+'.Money::format($price).')' : '');
    }

    /** @param Builder<OrderQuestion> $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }
}
