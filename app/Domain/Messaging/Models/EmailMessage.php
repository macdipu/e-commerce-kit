<?php

namespace App\Domain\Messaging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Log of automatic customer e-mails. `dedupe_key` is unique, so the same e-mail is never sent twice.
 *
 * @property int $id
 * @property int|null $order_id
 * @property string $event
 * @property string $dedupe_key
 * @property string $address_hash
 * @property string $status sending | sent | failed | waiting | limited (no room in the sending limits)
 * @property string|null $error
 * @property int $attempts
 * @property Carbon|null $sent_at
 * @property Carbon $created_at
 */
class EmailMessage extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'attempts' => 'integer'];
    }
}
