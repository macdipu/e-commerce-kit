<?php

namespace App\Domain\Landing\Design;

use App\Domain\Landing\LandingFonts;
use App\Domain\Landing\Models\LandingPage;

/**
 * The short instruction the shop owner pastes into their own AI assistant. It carries the
 * few rules that keep the shop working (order form, prices, photos, no code) and what the
 * owner told us about their photos; the owner adds below it how the page should look.
 */
final class DesignPrompt
{
    /** @param array<string, mixed> $answers product_photos, colour_photos, review_photos (numbers), has_video (bool) */
    public static function build(LandingPage $page, array $answers): string
    {
        $names = $page->products->map(fn ($lp) => $lp->product?->name)->filter()->unique()->values();
        $photos = array_filter([
            ($n = (int) ($answers['product_photos'] ?? 0)) > 0 ? "about $n product photos" : null,
            ($n = (int) ($answers['colour_photos'] ?? 0)) > 0 ? "about $n photos of different colours or sizes" : null,
            ($n = (int) ($answers['review_photos'] ?? 0)) > 0 ? "about $n screenshots of customer reviews" : null,
        ]);
        $fonts = implode(', ', array_map(fn (array $f) => "'".$f[1]."'", LandingFonts::FONTS));
        $video = ($answers['has_video'] ?? false)
            ? '7. Video: I have one YouTube video. Write <div data-video></div> once, where it should play.'
            : '7. Video: none. Do not add a video.';

        return implode("\n", [
            'Make a landing page for a Bangladeshi online shop as ONE complete HTML file. Mobile first. Write all page text in Bengali.',
            '',
            'Product'.($names->count() > 1 ? 's' : '').': '.($names->isNotEmpty() ? $names->implode(', ') : '(I will tell you below)'),
            'Photos I have: '.($photos !== [] ? implode(', ', $photos) : 'a few product photos').'. Make only as many photo places as I have photos.',
            '',
            'Rules. My shop system checks the file and refuses it if a rule is broken:',
            '1. One HTML file, all CSS in one <style> tag. No JavaScript, no <script>, no <form> or <input>, no SVG code (use emoji for icons), no files, fonts or links from other websites.',
            '2. Order form: never build one. Write {{order_form}} exactly once, on its own line, where the order form should be. The shop puts its real form there.',
            '3. Never type the product name or its price. Write {{product_name}}, {{price}} and {{old_price}} (the price before the offer; put it in its own <s> tag). Also available: {{shop_name}}, {{phone}}.',
            '4. Every order button is a link: <a href="#order">…</a>. A call button is <a href="tel:{{phone}}">…</a>.',
            '5. Photos: you cannot see my photos and must not ask me for them. Where one photo belongs write <img data-photo="short-name" data-shape="square" alt="what this photo should show">, with no src. Shapes: square, portrait (4:5), wide (16:9), natural (never cut: use it for screenshots). I put the real photo into each place afterwards, and it is cut to that shape.',
            '6. Several photos together (a slideshow, a review gallery): <div data-photos="short-name" data-show="slider" data-shape="square" data-note="what these photos are"></div>. data-show is slider or grid. Leave it empty; the shop draws the slideshow.',
            $video,
            '8. Fonts: only these font-family names work: '.$fonts.'. Otherwise use font-family: inherit.',
            '9. Colours: the shop colour is var(--brand) and the order button colour is var(--accent). Use them for buttons and highlights.',
            '10. Animation: add data-animate="fade", "up", "zoom", "left" or "right" to a section to make it appear on scroll. CSS @keyframes are also fine.',
            '11. It must fit a phone 360px wide: nothing wider than the screen, no position: fixed.',
            '',
            'Answer with the complete HTML file only.',
            '',
            'This is the page I want:',
            '(write here how the page should look and what it should say)',
        ]);
    }
}
