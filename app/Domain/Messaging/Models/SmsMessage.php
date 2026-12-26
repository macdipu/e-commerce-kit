<?php

namespace App\Domain\Messaging\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Log of every SMS (sent, failed or skipped). `dedupe_key` is unique, so the
 * same notification can never be sent twice (e.g. "order.15.shipped").
 *
 * @property int $id
 * @property string $phone
 * @property string $event
 * @property string $body
 * @property string $provider
 * @property string $status queued | sent | failed | waiting | limited (no room in the sending limits)
 * @property string|null $dedupe_key
 * @property int $attempts
 * @property array<string, mixed>|null $provider_response
 * @property string|null $error
 * @property int|null $order_id
 */
class SmsMessage extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['provider_response' => 'array', 'sent_at' => 'datetime', 'attempts' => 'integer'];
    }
}
