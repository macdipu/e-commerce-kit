<?php

namespace App\Domain\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer as SymfonySanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Cleans the owner's own HTML code on product pages (D-060). Wider than HtmlSanitizer so
 * designs can be copied in: style, class and id attributes, <video>/<audio>, and embeds
 * from video and map sites. Still removed: <script>, event handlers (onclick …), forms,
 * <style> tags (CSS has its own box) and iframes from any other site. This keeps a pasted
 * snippet from stealing shopper data or breaking checkout.
 */
final class CustomHtmlSanitizer
{
    /** Sites whose players or maps may be embedded with <iframe>. */
    public const EMBED_HOSTS = [
        'www.youtube.com', 'youtube.com', 'www.youtube-nocookie.com', 'player.vimeo.com',
        'www.facebook.com', 'web.facebook.com', 'www.google.com', 'maps.google.com', 'www.tiktok.com',
    ];

    private static ?SymfonySanitizer $instance = null;

    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        return trim(self::sanitizer()->sanitize($html));
    }

    private static function sanitizer(): SymfonySanitizer
    {
        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
            ->allowMediaSchemes(['https', 'http'])
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            ->allowAttribute('style', '*')
            ->allowAttribute('class', '*')
            ->allowAttribute('id', '*')
            ->allowAttribute('target', 'a')
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->allowElement('video', ['src', 'poster', 'controls', 'autoplay', 'muted', 'loop', 'playsinline', 'width', 'height', 'preload'])
            ->allowElement('audio', ['src', 'controls', 'loop', 'preload'])
            ->allowElement('source', ['src', 'type'])
            ->allowElement('iframe', ['src', 'width', 'height', 'title', 'allow', 'allowfullscreen', 'frameborder', 'loading'])
            ->forceAttribute('iframe', 'loading', 'lazy')
            ->forceAttribute('iframe', 'referrerpolicy', 'strict-origin-when-cross-origin')
            ->withAttributeSanitizer(new class implements AttributeSanitizerInterface
            {
                public function getSupportedElements(): array
                {
                    return ['iframe'];
                }

                public function getSupportedAttributes(): array
                {
                    return ['src'];
                }

                public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
                {
                    return CustomHtmlSanitizer::embedAllowed($value) ? $value : null;
                }
            })
            ->dropElement('form')
            ->dropElement('style')
            ->withMaxInputLength(200_000);

        return self::$instance ??= new SymfonySanitizer($config);
    }

    /** Only https players and maps from the sites above. */
    public static function embedAllowed(string $url): bool
    {
        $parts = parse_url(trim($url));

        return ($parts['scheme'] ?? '') === 'https' && in_array(strtolower($parts['host'] ?? ''), self::EMBED_HOSTS, true);
    }
}
