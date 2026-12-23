<?php

namespace App\Domain\Finance\Models;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money the shop spent on running itself. Goods bought (Purchases) and courier charges are not entered here:
 * the Profit page takes them from the orders.
 *
 * @property int $id
 * @property string $kind
 * @property int $amount poisha
 * @property Carbon $spent_on
 * @property string|null $note
 * @property int|null $user_id
 * @property bool $monthly comes back every month
 * @property int|null $copied_from
 */
class Expense extends Model
{
    public const KINDS = [
        'ads' => 'Ads', 'rent' => 'Rent', 'salary' => 'Salaries', 'packaging' => 'Packaging', 'delivery' => 'Own delivery & transport',
        'bills' => 'Electricity, internet & phone', 'software' => 'Website & software', 'fees' => 'Bank & payment fees', 'other' => 'Other',
    ];

    protected $fillable = ['kind', 'amount', 'spent_on', 'note', 'user_id', 'monthly', 'copied_from'];

    protected $attributes = ['monthly' => false];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'spent_on' => 'date', 'monthly' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}
