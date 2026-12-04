<?php

namespace App\Design\D2;

/**
 * The web logo v2 (client, 2026-12-03): the one-line (A) and two-line (B) lockups built from the client's masters by
 * scripts/brand/logo-v2.mjs (public/images/brand/v2, manifest.json: every file's real size) and rendered by
 * <x-d2.logo>. Never redrawn or recoloured: the masters are the original logo's own letters and shield, re-arranged.
 *
 * The header shows the one-line logo (A, 40 px; letters 15.4 px) at every width and zoom from 384 px windows: the
 * menu adapts to it instead (App\Design\D2\HeaderFit; owner, 2026-12-04). On phones it is as large as the bar allows
 * beside the menu button (at most 40 px; header.css); under 384 px, where one line would drop under 12 px letters,
 * the two-line logo (B, 40 px). The choice is a media query on the <picture> sources: nothing is swapped by script.
 */
final class Logo
{
    public const ALT = 'Summit Legal Consultancy';

    /** CSS heights (px): the header's one-line logo; the two-line logo on the narrowest phones. */
    public const HEADER_A = 40;

    public const PHONE_B = 40;

    /** The window width from which the header shows the one-line logo (under it: two lines). */
    public const ONE_LINE_FROM = 384;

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
}
