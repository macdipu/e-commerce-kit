<?php

namespace App\Domain\Landing\Design;

/**
 * Cleans the CSS of an owner's design (its <style> rules and every style="…" attribute).
 *
 * A browser can be made to contact another website from CSS alone (a background picture, a
 * font, an imported style sheet), which would let a design report every visitor to someone
 * else or pull in content nobody checked. So nothing here may name an address:
 *  - comments are removed, and outside quoted text every backslash is removed, because CSS
 *    lets any word be spelled with escapes ("\75rl(" is "url(");
 *  - url(…) survives only as a small picture written into the CSS itself (data:image);
 *  - image-set(), src(), element() and old script hooks are turned into "none(";
 *  - only @media, @keyframes, @supports and @container rules are kept. Every other at-rule
 *    (@import, @font-face, @layer, @property, @namespace …) is turned into a rule that never applies.
 * "<" is removed, so the text can never close its <style> tag.
 */
final class DesignCss
{
    public const MAX_BYTES = 150_000;

    private const AT_RULES = ['media', 'keyframes', '-webkit-keyframes', 'supports', 'container'];

    /** Comments, and quoted text ("…" or '…', which ends at a line break). */
    private const TOKENS = '~(/\*.*?(?:\*/|\z)|"(?:[^"\\\\\n]|\\\\.)*"?|\'(?:[^\'\\\\\n]|\\\\.)*\'?)~s';

    /**
     * @param  bool  $rules  true for a style sheet (selectors for "body" and "html" are pointed at the
     *                       design's own box); false for the value of a style attribute
     * @return array{0: string, 1: bool} the clean CSS, and whether anything that reaches outside was removed
     */
    public static function clean(string $css, bool $rules = true): array
    {
        $removed = false;
        $css = str_replace(['<', "\0", "\r", "\x01", "\x02"], '', $css);
        if (strlen($css) > self::MAX_BYTES) {
            $css = mb_strcut($css, 0, self::MAX_BYTES);
        }
        $parts = preg_split(self::TOKENS, $css, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return ['', true];
        }

        $out = '';
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                // A comment is dropped; quoted text is kept as it is (it cannot name an address by itself).
                $out .= str_starts_with($part, '/*') ? ' ' : $part;

                continue;
            }
            $part = str_replace('\\', '', $part);
            $part = (string) preg_replace_callback('/@([a-zA-Z-]*)/', function (array $m) use (&$removed) {
                if (in_array(strtolower($m[1]), self::AT_RULES, true)) {
                    return $m[0];
                }
                $removed = true;

                return '@media not all';
            }, $part);
            $part = (string) preg_replace('/(?:-webkit-)?image-set\s*\(|\b(?:src|element|expression|paint)\s*\(/i', 'none(', $part, -1, $functions);
            $part = (string) preg_replace('/javascript\s*:|vbscript\s*:|behavior\s*:|-moz-binding\s*:/i', 'none:', $part, -1, $hooks);
            $removed = $removed || $functions > 0 || $hooks > 0;
            if ($rules) {
                $part = (string) preg_replace('/(?<![\w.#-])body(?![\w-])/', '.hs-body', $part);
                $part = (string) preg_replace('/(?<![\w.#-])html(?![\w-])|:root\b/', ':host', $part);
            } else {
                $part = str_replace(['{', '}'], '', $part);
            }
            $out .= $part;
        }

        // url(…): only a small picture written into the CSS itself.
        $out = (string) preg_replace_callback('/url\(\s*("[^"\n]*"|\'[^\'\n]*\'|[^)"\'\n]*)\s*\)/i', function (array $m) use (&$removed) {
            if (preg_match('/^[\'"]?data:image\/(png|jpe?g|webp|gif);base64,[A-Za-z0-9+\/=]+[\'"]?$/i', trim($m[1]))) {
                return $m[0];
            }
            $removed = true;

            return 'none';
        }, $out);
        // Anything still spelled url( was not closed properly: switch it off as well.
        $out = (string) preg_replace('/url\(/i', 'none(', self::protectDataUrls($out, $held), -1, $unclosed);
        $removed = $removed || $unclosed > 0;
        $out = strtr($out, $held);

        return [trim($out), $removed];
    }

    /** The value of one style="…" attribute, cleaned. */
    public static function inline(string $style): string
    {
        return self::clean($style, false)[0];
    }

    /**
     * Swap the allowed data pictures for placeholders so the "any url( left over" pass does
     * not touch them.
     *
     * @param  array<string, string>|null  $held  placeholder => original, filled by this call
     *
     * @param-out  array<string, string>  $held
     */
    private static function protectDataUrls(string $css, ?array &$held): string
    {
        $held = [];

        return (string) preg_replace_callback('/url\(\s*[\'"]?data:image\/(?:png|jpe?g|webp|gif);base64,[A-Za-z0-9+\/=]+[\'"]?\s*\)/i', function (array $m) use (&$held) {
            $key = "\x01".count($held)."\x02";
            $held[$key] = $m[0];

            return $key;
        }, $css);
    }
}
