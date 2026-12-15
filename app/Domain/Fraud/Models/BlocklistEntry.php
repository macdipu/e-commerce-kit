<?php

namespace App\Domain\Fraud\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $type phone | ip
 * @property string $value
 * @property string $reason
 * @property Carbon|null $expires_at
 * @property int|null $user_id
 */
class BlocklistEntry extends Model
{
    protected $fillable = ['type', 'value', 'reason', 'expires_at', 'user_id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    /** @param Builder<BlocklistEntry> $query */
    public function scopeCurrent(Builder $query): void
    {
        $query->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
