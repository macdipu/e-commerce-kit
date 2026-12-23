<?php

namespace App\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Settings\AppMode;
use App\Domain\Settings\PublicDemo;
use Database\Factories\UserFactory;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * A staff member who can log in to the admin panel. Customers are a separate
 * model (Phase 4). `is_active`, `two_factor_required`, `avatar_path` and `locale`
 * are intentionally not mass assignable.
 *
 * @property int|null $branch_id the only branch they work in; empty = all branches
 */
#[Fillable(['name', 'email', 'phone', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    use HasRoles {
        checkPermissionTo as private rolePermits;
    }

    protected string $guard_name = 'web';

    /** Defaults for columns added later, so a just-created model reads them without a reload. */
    protected $attributes = ['branch_id' => null, 'avatar_path' => null, 'locale' => null, 'two_factor_required' => false];

    /** @return BelongsTo<Branch, $this> the only branch they work in; none = all branches (Branches::of) */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** A demo-store staff account (public password); never usable on a live shop. */
    public function isDemoAccount(): bool
    {
        $email = strtolower((string) $this->email);

        // The public demo login ("admin") counts too, so it can never sign in on a live shop.
        return $email === PublicDemo::LOGIN || str_ends_with($email, '@'.DemoSeeder::DEMO_EMAIL_DOMAIN);
    }

    /** Active, and not a demo account on a live shop. Checked at login and on every admin request. */
    public function maySignIn(): bool
    {
        return (bool) $this->is_active && ! (AppMode::isProduction() && $this->isDemoAccount());
    }

    /**
     * The shop requires this person to use two-step verification and they have not
     * turned it on yet: the admin sends them to My profile until they do.
     */
    public function mustSetUpTwoFactor(): bool
    {
        return (bool) ($this->attributes['two_factor_required'] ?? false) && ($this->attributes['two_factor_confirmed_at'] ?? null) === null;
    }

    /** Public URL of the profile photo, or null (the admin shows initials instead). */
    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar_path ? Storage::disk('public')->url($this->avatar_path) : null;
    }

    /**
     * Every permission check for staff ends here. A deactivated account (or a demo
     * account on a live shop) is refused whatever roles it still has.
     *
     * @param  mixed  $permission
     * @param  string|null  $guardName
     */
    public function checkPermissionTo($permission, $guardName = null): bool
    {
        return $this->maySignIn() && $this->rolePermits($permission, $guardName);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'preferences' => 'array',
            'two_factor_required' => 'boolean',
            'password' => 'hashed',
        ];
    }
}
