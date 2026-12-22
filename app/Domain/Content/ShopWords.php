<?php

namespace App\Domain\Content;

use App\Domain\Settings\SettingsRepository;
use App\Domain\Settings\SiteSettings;
use Illuminate\Contracts\Translation\Loader;
use Throwable;

/**
 * The owner's own words for the shop ("Add to cart" → "Order now"), per language.
 * Wraps Laravel's translation loader, so every __() call in the shop uses them.
 * Kept in the settings words.en and words.bn as original text => own text.
 */
class ShopWords implements Loader
{
    public function __construct(private Loader $files) {}

    public function load($locale, $group, $namespace = null)
    {
        $lines = $this->files->load($locale, $group, $namespace);

        return $group === '*' && $namespace === '*' ? array_replace($lines, self::own((string) $locale)) : $lines;
    }

    public function addNamespace($namespace, $hint)
    {
        $this->files->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path)
    {
        $this->files->addJsonPath($path);
    }

    public function namespaces()
    {
        return $this->files->namespaces();
    }

    /** @param  array<int, mixed>  $arguments */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->files->{$method}(...$arguments);
    }

    /** @return array<string, string> */
    public static function own(string $locale): array
    {
        if (! isset(SiteSettings::LOCALES[$locale]) || config('hellosquare.setup')) {
            return [];
        }
        try {
            $own = app(SettingsRepository::class)->get('words.'.$locale);
        } catch (Throwable) {
            return []; // no database yet
        }

        return is_array($own) ? array_filter($own, 'is_string') : [];
    }

    /**
     * Every text of the shop with its normal wording in this language.
     *
     * @return array<string, string>
     */
    public static function all(string $locale): array
    {
        $bangla = (array) json_decode((string) file_get_contents(lang_path('bn.json')), true);

        return $locale === 'bn' ? $bangla : array_combine(array_keys($bangla), array_keys($bangla));
    }

    /**
     * Parts the shop fills in (":count", ":amount") must stay, and so must the "|" between one and many.
     *
     * @return string|null what is wrong, in plain words
     */
    public static function problem(string $original, string $own): ?string
    {
        preg_match_all('/:[a-z_]+/i', $original, $m);
        $missing = array_filter(array_unique($m[0]), fn (string $part) => preg_match('/'.preg_quote($part, '/').'(?![a-z_])/i', $own) !== 1);
        if ($missing !== []) {
            return 'Keep '.implode(' and ', $missing).' in the text. The shop puts the real value there.';
        }
        if (substr_count($original, '|') !== substr_count($own, '|')) {
            return 'Keep the | sign: the text before it is for one, the text after it for more than one.';
        }

        return null;
    }
}
