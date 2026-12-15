<?php

namespace App\Domain\Media;

/**
 * One set of rules for every upload in the project: only photos (JPG, PNG, WebP; checked from the
 * file's content, not its name), a size limit, a pixel limit and a limit on how many at once.
 *
 * Photos are made smaller in the browser before they are sent (resources/js/app.js, hsShrink), so a
 * normal phone photo arrives well under the limit; the limit is for anyone who skips that step.
 * After upload, ImageProcessor re-encodes every photo to WebP in the sizes the page needs, which
 * also removes hidden data (location, camera details, anything smuggled inside the file).
 */
final class UploadRules
{
    /** Largest file accepted, in KB (the server allows a little more, see scripts/install.sh). */
    public const MAX_KB = 8192;

    /** Largest width or height accepted: keeps image processing inside the memory of a small server. */
    public const MAX_PIXELS = 4000;

    public const MIMES = 'jpg,jpeg,png,webp';

    /** @return list<string> */
    public static function photo(bool $required = false, int $minPixels = 0): array
    {
        $dimensions = 'dimensions:max_width='.self::MAX_PIXELS.',max_height='.self::MAX_PIXELS
            .($minPixels > 0 ? ',min_width='.$minPixels.',min_height='.$minPixels : '');

        return [$required ? 'required' : 'nullable', 'image', 'mimes:'.self::MIMES, 'max:'.self::MAX_KB, $dimensions];
    }

    /** Rules for a list of photos: [listRules, eachPhotoRules]. @return array{0: list<string>, 1: list<string>} */
    public static function photos(int $maxCount): array
    {
        return [['array', 'max:'.$maxCount], self::photo(required: true)];
    }

    /** Plain-English errors shared by every upload. @return array<string, string> */
    public static function messages(string $field): array
    {
        return [
            $field.'.image' => __('Please choose a photo (JPG, PNG or WebP).'),
            $field.'.mimes' => __('Please choose a photo (JPG, PNG or WebP).'),
            $field.'.max' => __('The photo is too large (at most :mb MB).', ['mb' => self::MAX_KB / 1024]),
            $field.'.dimensions' => __('The photo is too big in pixels (at most :px × :px).', ['px' => self::MAX_PIXELS]),
            $field.'.uploaded' => __('The photo could not be uploaded. Please try a smaller one.'),
        ];
    }
}
