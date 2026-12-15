<?php

namespace App\Domain\Tracking\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $platform
 * @property string $event_name
 * @property string $event_id
 * @property int|null $order_id
 * @property array<string, mixed> $payload
 * @property string $status
 * @property int $attempts
 * @property array<string, mixed>|null $response
 * @property string|null $error
 */
class TrackingEvent extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'response' => 'array', 'sent_at' => 'datetime', 'attempts' => 'integer'];
    }
}
