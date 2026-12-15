<?php

namespace App\Domain\Fraud\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A phone number staff marked as trusted (Fraud check → Mark as trusted).
 * RiskEngine lets it through without other checks; a blocklisted number still wins.
 *
 * @property int $id
 * @property string $phone 01XXXXXXXXX
 * @property string|null $note
 * @property int|null $user_id
 */
class TrustedPhone extends Model
{
    protected $fillable = ['phone', 'note', 'user_id'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function has(string $phone): bool
    {
        return self::query()->where('phone', $phone)->exists();
    }
}
