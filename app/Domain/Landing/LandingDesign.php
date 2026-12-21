<?php

namespace App\Domain\Landing;

use Illuminate\Support\Facades\Storage;

/**
 * Turns a block's design options (SectionTypes::design()) into the class and style of the
 * wrapper around it on the landing page. Values are checked again here, so a page saved
 * long ago (or a hand-edited database row) can never put arbitrary CSS on the page.
 */
final class LandingDesign
{
    /** @return array{class: string, style: string, dark: bool, hasBg: bool, animate: string, font: string} */
    public static function wrap(array $design): array
    {
        $d = SectionData::clean('spacer', ['design' => $design])['design'];
        $style = '';
        $dark = false;
        $hasBg = true;
        $class = [];

        switch ($d['bg']) {
            case 'soft':
                $class[] = 'bg-stone-50';
                break;
            case 'brand':
                $class[] = 'bg-brand';
                $dark = true;
                break;
            case 'dark':
                $class[] = 'bg-stone-900';
                $dark = true;
                break;
            case 'color':
                $style = 'background-color:'.$d['bg_color'].';';
                $dark = self::isDark($d['bg_color']);
                break;
            case 'gradient':
                $angle = ['down' => '180deg', 'right' => '90deg'][$d['bg_angle']] ?? '135deg';
                $style = 'background-image:linear-gradient('.$angle.','.$d['bg_color'].','.$d['bg_color2'].');';
                $dark = self::isDark($d['bg_color']) && self::isDark($d['bg_color2']);
                break;
            case 'image':
                if ($d['bg_image'] === '') {
                    $hasBg = false;
                    break;
                }
                $url = Storage::disk(config('hellosquare.media_disk'))->url($d['bg_image']);
                $o = ((int) $d['overlay']) / 100;
                $style = 'background-image:linear-gradient(rgba(0,0,0,'.$o.'),rgba(0,0,0,'.$o.')),url(\''.str_replace(["'", '"', '(', ')', ' '], ['%27', '%22', '%28', '%29', '%20'], $url).'\');background-size:cover;background-position:center;';
                $dark = $o >= 0.3;
                break;
            default:
                $hasBg = false;
        }

        if ($d['text'] === 'light') {
            $dark = true;
        } elseif ($d['text'] === 'dark') {
            $dark = false;
        } elseif ($d['text'] === 'custom') {
            $dark = false;
            $class[] = 'lp-ink';
            $style .= '--lp-ink:'.$d['text_color'].';';
        }
        if ($d['heading_color'] !== '') {
            $class[] = 'lp-hc';
            $style .= '--lp-hc:'.$d['heading_color'].';';
        }
        if ($family = LandingFonts::family($d['font'])) {
            $style .= 'font-family:'.$family.';';
        }
        foreach (['heading_size' => 'lp-h-', 'text_size' => 'lp-t-'] as $key => $prefix) {
            if ($d[$key] !== 'normal') {
                $class[] = $prefix.$d[$key];
            }
        }
        if ($d['align'] !== 'auto') {
            $class[] = 'lp-al-'.$d['align'];
        }
        if ($dark) {
            $class[] = 'lp-dark';
        }
        $class[] = match ($d['spacing']) {
            'small' => 'lp-tight',
            'large' => 'py-6 sm:py-10',
            default => '',
        };
        $class[] = match ($d['show_on']) {
            'phone' => 'md:hidden',
            'computer' => 'hidden md:block',
            default => '',
        };

        return ['class' => trim(implode(' ', array_filter($class))), 'style' => $style, 'dark' => $dark, 'hasBg' => $hasBg, 'animate' => $d['animate'] === 'none' ? '' : $d['animate'], 'font' => $d['font']];
    }

    /** Is a #rrggbb colour dark enough for white text? */
    public static function isDark(string $hex): bool
    {
        if (! preg_match(SectionTypes::COLOR_PATTERN, $hex)) {
            return false;
        }
        [$r, $g, $b] = array_map('hexdec', str_split(substr($hex, 1), 2));

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) < 150;
    }
}
