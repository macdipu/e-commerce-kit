<?php

namespace App\Domain\Settings\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One saved setting. Read/write through SettingsRepository, never directly,
 * so caching, encryption and env overrides are applied consistently.
 *
 * @property string $group
 * @property string $key
 * @property string|null $value
 * @property bool $is_secret
 */
class Setting extends Model
{
    protected $fillable = ['group', 'key', 'value', 'is_secret'];

    protected function casts(): array
    {
        return ['is_secret' => 'boolean'];
    }
}
