<?php

namespace App\Domain\Landing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The shop owner's own design of a landing page: an HTML file (usually written by their
 * AI assistant) that was checked and cleaned, plus the photos they put into its photo places.
 *
 * @property int $id
 * @property int $landing_page_id
 * @property string|null $html
 * @property string|null $css
 * @property string|null $signature
 * @property list<array{name: string, kind: string, shape: string, show: string, note: string}>|null $slots
 * @property array<string, list<string>>|null $photos
 * @property string|null $video_url
 * @property array<string, mixed>|null $answers
 */
class LandingPageDesign extends Model
{
    protected $fillable = ['landing_page_id', 'html', 'css', 'signature', 'slots', 'photos', 'video_url', 'answers'];

    protected function casts(): array
    {
        return ['slots' => 'array', 'photos' => 'array', 'answers' => 'array'];
    }

    /** @return BelongsTo<LandingPage, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(LandingPage::class, 'landing_page_id');
    }

    /**
     * A file has been checked and saved, and the saved page is still exactly what the check
     * produced. A row changed any other way (by hand, by another program) is not shown.
     */
    public function isReady(): bool
    {
        return trim((string) $this->html) !== '' && $this->signature !== null
            && hash_equals(self::sign((string) $this->html, (string) $this->css), $this->signature);
    }

    /** Has a design, but it no longer matches what the check saved: the file must be brought again. */
    public function wasAltered(): bool
    {
        return trim((string) $this->html) !== '' && ! $this->isReady();
    }

    /** Seal of a checked page, made with the shop's own secret key. */
    public static function sign(string $html, string $css): string
    {
        return hash_hmac('sha256', $html."\n--css--\n".$css, (string) config('app.key'));
    }

    /** @return list<string> photos chosen for one photo place */
    public function photosFor(string $slot): array
    {
        return array_values(array_filter((array) ($this->photos[$slot] ?? []), 'is_string'));
    }

    /** Photo places that still have no photo. @return list<string> */
    public function emptySlots(): array
    {
        return array_values(array_filter(array_column((array) $this->slots, 'name'), fn ($name) => $this->photosFor((string) $name) === []));
    }
}
