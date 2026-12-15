<?php

namespace App\Domain\Access\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * Append-only record of a sensitive admin action.
 *
 * @property array<string, mixed>|null $old_values
 * @property array<string, mixed>|null $new_values
 * @property-read User|null $user
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /** Plain words for the actions people see most; others are spelled out from the code. */
    private const WORDS = [
        'order.status_changed' => 'Changed order status',
        'order.edited' => 'Edited order',
        'order.assigned' => 'Assigned order',
        'shipment.booked' => 'Sent to courier',
        'shipment.cancelled' => 'Cancelled courier booking',
        'product.deleted' => 'Deleted product',
        'product.status_changed' => 'Changed product status',
        'inventory.adjusted' => 'Adjusted stock',
        'user.created' => 'Added employee',
        'user.updated' => 'Edited employee',
        'user.activated' => 'Activated employee',
        'user.deactivated' => 'Suspended employee',
        'user.roles_updated' => 'Changed employee roles',
        'role.created' => 'Created role',
        'role.updated' => 'Edited role',
        'role.deleted' => 'Deleted role',
        'role.permissions_updated' => 'Changed role permissions',
        'profile.updated' => 'Updated own profile',
        'profile.password_changed' => 'Changed own password',
        'profile.two_factor_enabled' => 'Turned on two-step verification',
        'profile.two_factor_disabled' => 'Turned off two-step verification',
        'user.two_factor_reset' => "Reset an employee's two-step verification",
        'user.rescued' => 'Account rescued from the server',
        'auth.password_reset_by_email' => 'Reset password by email link',
        'customer.number_changed' => "Changed a customer's mobile number",
        'customer.signed_out_everywhere' => 'Signed a customer out everywhere',
        'profile.sessions_signed_out' => 'Signed out other devices',
        'audit_log.exported' => 'Exported the audit log',
        'payment.refunded' => 'Refunded payment',
    ];

    protected $fillable = [
        'user_id', 'action', 'auditable_type', 'auditable_id',
        'old_values', 'new_values', 'ip', 'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphTo<Model, $this> */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    /** "order.status_changed" → "Changed order status". */
    public static function describe(string $action): string
    {
        return self::WORDS[$action] ?? Str::ucfirst(trim((string) preg_replace('/[._-]+/', ' ', $action)));
    }

    /** What the action was done to, e.g. "Order #12" (empty when nothing). */
    public function targetLabel(): string
    {
        if (! $this->auditable_type) {
            return '';
        }

        return Str::headline(class_basename($this->auditable_type)).($this->auditable_id ? ' #'.$this->auditable_id : '');
    }

    /** One short line for the Detail column: "status: pending → confirmed", or the changed field names. */
    public function summary(): string
    {
        $old = is_array($this->old_values) ? $this->old_values : [];
        $new = is_array($this->new_values) ? $this->new_values : [];
        $changed = [];
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $key) {
            if (($old[$key] ?? null) != ($new[$key] ?? null)) {
                $changed[] = $key;
            }
        }
        if ($changed === []) {
            return '';
        }
        if (count($changed) === 1) {
            $key = $changed[0];
            $from = $old[$key] ?? null;
            $to = $new[$key] ?? null;
            if ((is_scalar($from) || $from === null) && (is_scalar($to) || $to === null)) {
                $fmt = fn ($v) => $v === null || $v === '' ? 'empty' : (is_bool($v) ? ($v ? 'yes' : 'no') : Str::limit((string) $v, 40));

                return str_replace('_', ' ', (string) $key).': '.($old === [] ? $fmt($to) : $fmt($from).' → '.$fmt($to));
            }
        }

        return Str::limit('Changed '.implode(', ', array_map(fn ($k) => str_replace('_', ' ', (string) $k), $changed)), 80);
    }
}
