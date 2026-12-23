<?php

namespace App\Domain\Branches\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A shop or warehouse. Exactly one is the main branch: the website sells its stock.
 *
 * @property int $id
 * @property string $name
 * @property string|null $address
 * @property string|null $phone
 * @property bool $is_main
 * @property bool $is_active
 */
class Branch extends Model
{
    protected $attributes = ['is_main' => false, 'is_active' => true, 'address' => null, 'phone' => null];

    protected $fillable = ['name', 'address', 'phone', 'is_active'];

    protected function casts(): array
    {
        return ['is_main' => 'boolean', 'is_active' => 'boolean'];
    }

    /** What branch_id holds for this branch: empty for the main one. */
    public function key(): ?int
    {
        return $this->is_main ? null : $this->id;
    }

    /** @return HasMany<User, $this> */
    public function staff(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<BranchStock, $this> */
    public function stock(): HasMany
    {
        return $this->hasMany(BranchStock::class);
    }
}
