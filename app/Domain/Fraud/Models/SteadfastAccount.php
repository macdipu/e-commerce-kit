<?php

namespace App\Domain\Fraud\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A Steadfast merchant login used for customer fraud checks. The password is encrypted with
 * APP_KEY and never sent anywhere except Steadfast.
 *
 * @property int $id
 * @property string $email
 * @property string $password
 * @property bool $is_active
 * @property int|null $daily_limit
 * @property int|null $used_today
 * @property int|null $remaining
 * @property Carbon|null $exhausted_until
 * @property Carbon|null $last_checked_at
 * @property string|null $last_error
 */
class SteadfastAccount extends Model
{
    protected $fillable = ['email', 'password', 'is_active'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
            'is_active' => 'boolean',
            'daily_limit' => 'integer',
            'used_today' => 'integer',
            'remaining' => 'integer',
            'exhausted_until' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeUsable(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('exhausted_until')->orWhere('exhausted_until', '<=', now()))
            ->orderBy('id');
    }

    /** A used-up account is not searched again for 24 hours (owner's choice, D-046). */
    public static function nextReset(): Carbon
    {
        return now()->addDay();
    }

    /** Steadfast's last answer says this account's limit is used up (e.g. 10 of 10, 15 of 15). */
    public function limitReached(): bool
    {
        return $this->remaining === 0
            || ($this->daily_limit !== null && $this->used_today !== null && $this->used_today >= $this->daily_limit);
    }

    public function isResting(): bool
    {
        return $this->exhausted_until !== null && $this->exhausted_until->isFuture();
    }

    /**
     * All switched-on accounts together, for the Fraud check page's counter: how many accounts, searches left today
     * and the daily total. An account not used yet today counts its full daily limit (Steadfast's limit is per day);
     * an account whose limit Steadfast never told us is counted in `unknown`.
     *
     * @return array{accounts: int, left: int, limit: int, unknown: int, resting: int}
     */
    public static function usageToday(): array
    {
        $out = ['accounts' => 0, 'left' => 0, 'limit' => 0, 'unknown' => 0, 'resting' => 0];
        foreach (self::query()->where('is_active', true)->get() as $acc) {
            $out['accounts']++;
            $left = $acc->checksLeftToday() ?? $acc->daily_limit;
            if ($acc->isResting()) {
                $out['resting']++;
            }
            if ($left === null) {
                $out['unknown']++;

                continue;
            }
            $out['left'] += $left;
            $out['limit'] += $acc->daily_limit ?? $left;
        }

        return $out;
    }

    /** Checks left today, when Steadfast told us (null = not known yet today). */
    public function checksLeftToday(): ?int
    {
        if ($this->isResting()) {
            return 0;
        }
        $checkedToday = $this->last_checked_at?->copy()->timezone('Asia/Dhaka')->isSameDay(now('Asia/Dhaka')) ?? false;

        return $checkedToday ? $this->remaining : null;
    }
}
