<?php

namespace App\Domain\Catalog\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One product file: checked first (preview), then worked through in the background (ImportProducts).
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $file_name
 * @property string $status
 * @property string $new_status
 * @property list<array{line: int, rows: list<array<string, mixed>>}>|null $items
 * @property list<string>|null $unused
 * @property int $total
 * @property int $position
 * @property int $created_count
 * @property int $updated_count
 * @property int $same_count
 * @property int $failed_count
 * @property list<array{line: int, name: string, text: string}>|null $problems
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 * @property-read User|null $user
 */
class ProductImport extends Model
{
    public const PREVIEW = 'preview';

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const STOPPED = 'stopped';

    protected $guarded = ['*'];

    protected $attributes = ['status' => self::PREVIEW, 'new_status' => 'draft', 'position' => 0, 'created_count' => 0, 'updated_count' => 0, 'same_count' => 0, 'failed_count' => 0];

    protected function casts(): array
    {
        return ['items' => 'json:unicode', 'problems' => 'json:unicode', 'unused' => 'json:unicode', 'finished_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
