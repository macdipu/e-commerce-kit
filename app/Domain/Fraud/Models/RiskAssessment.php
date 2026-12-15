<?php

namespace App\Domain\Fraud\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $phone
 * @property int|null $checkout_session_id
 * @property int|null $order_id
 * @property int $score
 * @property string $decision
 * @property list<string> $reasons
 * @property array<string, mixed> $signals
 */
class RiskAssessment extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['reasons' => 'array', 'signals' => 'array', 'score' => 'integer', 'created_at' => 'datetime'];
    }
}
