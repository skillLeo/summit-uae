<?php

namespace App\Design\D2;

/**
 * The web logo v2 (client, 2026-12-03): the one-line (A) and two-line (B) lockups built from the client's masters by
 * scripts/brand/logo-v2.mjs (public/images/brand/v2, manifest.json: every file's real size) and rendered by
 * <x-d2.logo>. Never redrawn or recoloured: the masters are the original logo's own letters and shield, re-arranged.
 *
 * The header chooses the layout from the measured header (resources/brand/logo-v2/header-measure.json, written by
 * scripts/brand/logo-measure.mjs with the real fonts): one line only where A (40 px) fits beside the full menu (its
 * labels, with or without the Blog link) and the language button in the 1200 px content width, from the window width
 * where it does; two lines everywhere else. The choice is a media query on the <picture> sources and the same query in
 * CSS (one source of numbers: this class), so nothing is swapped by script and nothing flickers.
 */
final class Logo
{
    public const ALT = 'Summit Legal Consultancy';

    /** CSS heights (px): the header (top, compact), phones, the footer, the menu sheet. */
    public const HEADER_A = 40;

    public const HEADER_B = 56;

    public const COMPACT_A = 36;

    public const COMPACT_B = 44;

    public const PHONE_B = 40;

    /** The space the header keeps between the logo and the first label (header.js BRAND_GAP) and its side padding. */
    private const BRAND_GAP = 32;

    private const BAR_GAP = 16;

    private const PAD = 32;

    private const CONTAINER = 1200;

    /** @return array<string, mixed> */
    public static function manifest(): array
    {
        static $manifest = null;
        if ($manifest === null) {
            $file = public_path('images/brand/v2/manifest.json');
            $manifest = is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
        }

        return $manifest;
    }

    /** [width, height] in CSS px of a layout ('a' | 'b') at a height. */
    public static function size(string $layout, int $height): array
    {
        $s = self::manifest()['layouts'][$layout]['sizes'][$height] ?? null;

        return $s === null ? [0, $height] : [(int) $s['width'], (int) $s['height']];
    }

    /** The letters' (cap) height in CSS px of a layout at a height. */
    public static function capHeight(string $layout, float $height): float
    {
        return round($height * (float) (self::manifest()['layouts'][$layout]['capRatio'] ?? 0), 1);
    }

    /** A file URL (versioned name: a new logo never meets a cached old one). */
    public static function url(string $layout, int $height, int $density = 1, string $format = 'png'): string
    {
        return asset('images/brand/v2/logo-'.$layout.'-'.$height.'@'.$density.'x.'.(self::manifest()['version'] ?? 'v2').'.'.$format);
    }

    public static function srcset(string $layout, int $height, string $format): string
    {
        return implode(', ', array_map(fn (int $d) => self::url($layout, $height, $d, $format).' '.$d.'x', [1, 2, 3]));
    }

    /**
     * The window width from which the header shows the one-line logo in a language, or null where it never fits (the
     * full menu, the language button and A need more than the 1200 px content width).
     */
    public static function oneLineFrom(string $locale, bool $blog): ?int
    {
        $m = self::measured()[$locale] ?? null;
        if ($m === null) {
            return null;
        }
        [$width] = self::size('a', self::HEADER_A);
        $needs = $width + self::BRAND_GAP + (float) $m['labels'] + ($blog ? (float) $m['blog'] : 0) + self::BAR_GAP + (float) $m['tools'] + 8;

        return $needs <= self::CONTAINER ? max(1024, (int) ceil($needs + 2 * self::PAD)) : null;
    }

    /**
     * The window width from which the full menu rides in the header's bar beside the two-line logo (header.js decides
     * after the first paint, with the same rule; <x-d2.shell.header> applies this guess before it, so the page does not
     * move when the script runs: CLS 0), or null where it never does. Measured widths, 2 px of slack.
     */
    public static function inlineFrom(string $locale, bool $blog): ?int
    {
        $m = self::measured()[$locale] ?? null;
        if ($m === null) {
            return null;
        }
        [$width] = self::size('b', self::HEADER_B);
        $needs = $width + self::BRAND_GAP + (float) $m['labels'] + ($blog ? (float) $m['blog'] : 0) + self::BAR_GAP + (float) $m['tools'];

        return $needs <= self::CONTAINER ? max(1024, (int) ceil($needs + 2 * self::PAD + 2)) : null;
    }

    /** @return array<string, array{labels: float, blog: float, tools: float}> */
    public static function measured(): array
    {
        static $m = null;
        if ($m === null) {
            $file = resource_path('brand/logo-v2/header-measure.json');
            $m = is_file($file) ? (array) (json_decode((string) file_get_contents($file), true)['locales'] ?? []) : [];
        }

        return $m;
    }
}
