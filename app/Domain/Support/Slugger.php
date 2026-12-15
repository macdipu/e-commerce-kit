<?php

namespace App\Domain\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;

final class Slugger
{
    /**
     * A URL slug unique within the model's table, e.g. "mustard-oil", "mustard-oil-2".
     * Bangla text is transliterated ("সরিষার তেল" → "srishar-tel").
     *
     * @param  class-string<Model>  $modelClass
     */
    public static function unique(string $modelClass, string $source, ?int $ignoreId = null, string $column = 'slug'): string
    {
        $base = Str::limit(Str::slug($source), 180, '') ?: 'item-'.Str::lower(Str::random(6));
        $slug = $base;
        $i = 2;

        /** @var Model $model */
        $model = new $modelClass;
        // Include soft-deleted rows: their slugs are still taken (restore must not clash).
        $softDeletes = in_array(SoftDeletes::class, class_uses_recursive($model), true);
        $query = fn (string $candidate) => $model->newQuery()
            ->when($softDeletes, fn ($q) => $q->withoutGlobalScope(SoftDeletingScope::class))
            ->where($column, $candidate)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        while ($query($slug)) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
