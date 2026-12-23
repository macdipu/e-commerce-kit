<?php

namespace App\Domain\Handover\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A table with its own QR code (/table/{token}).
 *
 * @property int $id
 * @property string $name
 * @property string $token
 * @property bool $is_active
 */
class DiningTable extends Model
{
    protected $fillable = ['name', 'token', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public static function newToken(): string
    {
        return Str::lower(Str::random(20));
    }

    public function url(): string
    {
        return route('table', ['token' => $this->token]);
    }
}
