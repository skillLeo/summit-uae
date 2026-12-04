<?php

namespace App\Design\D2;

/**
 * The header's links beside the one-line logo (owner, 2026-12-04: the logo stays one line, the menu adapts; the
 * "priority+" pattern). The header is one row: the logo, the links that fit, "More" with the others, the language
 * menu. The links keep their order on screen; where they do not all fit, the least important ones (config
 * summit.nav_priority, read from the end) move into "More". Fewer than two left: no links at all, the menu button
 * (the menu sheet) instead. Phones (under 768 px) always show the menu button.
 *
 * Before the first paint the server knows the answer: every label's width in every language was measured with the
 * real fonts (resources/brand/header-measure.json, scripts/brand/header-measure.mjs), so css() writes the exact
 * container queries for the page (a nonce'd <style> in <x-d2.shell.header>): the page never changes once its script
 * runs. modules/header.js measures again once the fonts are in (another text size, a label changed in the CMS) and
 * takes over (.is-fitted); it reaches the same result wherever the measurements hold.
 *
 * The bar's content is the header's width less its side padding (20 px, 24 from 640, 32 from 1024, 40 from 1440),
 * at most 1440 px; in it: the logo with its 16 px clear space (start), the 16 px gap, the links (and "More"), the gap,
 * the language menu.
 */
final class HeaderFit
{
    public const MIN_LINKS = 2;

    private const MAX = 1440;

    /** The header width where the links first show (under it the menu button: header.css, 48rem). */
    private const NAV_FROM = 768;

    /** Wider than this the bar's content no longer grows: every answer holds from here on. */
    private const SCAN_TO = 1600;

    /** @return array<string, mixed> */
    public static function measured(): array
    {
        static $m = null;
        if ($m === null) {
            $file = resource_path('brand/header-measure.json');
            $m = is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
        }

        return $m;
    }

    /** The bar's content width at a header width (CSS px). */
    public static function content(float $width): float
    {
        $pad = $width < 640 ? 20 : ($width < 1024 ? 24 : ($width < 1440 ? 32 : 40));

        return min(self::MAX, $width - 2 * $pad);
    }

    /** The nav keys by importance: config summit.nav_priority first, the others after them in their own order. */
    public static function priority(array $keys): array
    {
        $order = array_values(array_intersect((array) config('summit.nav_priority', []), $keys));

        return array_values(array_merge($order, array_diff($keys, $order)));
    }

    /**
     * A label's width in a language: measured; a label that is no longer the measured one (the CMS) or was never
     * measured is estimated from the language's measured letters (modules/header.js measures it for real).
     */
    public static function width(string $locale, string $key, string $label): ?float
    {
        $m = self::measured()['locales'][$locale] ?? null;
        if ($m === null) {
            return null;
        }
        $item = $m['items'][$key] ?? null;
        if ($item !== null && $item['label'] === $label) {
            return (float) $item['width'];
        }
        $pad = (float) ($m['pad'] ?? 24);
        $chars = 0;
        $text = 0.0;
        foreach ($m['items'] as $measured) {
            $chars += mb_strlen($measured['label']);
            $text += $measured['width'] - $pad;
        }

        return $chars > 0 ? round($pad + mb_strlen($label) * $text / $chars, 1) : null;
    }

    /**
     * Which links show at a bar content width: [shown keys, keys in "More", collapsed]. The same rule as header.js
     * priorityFit(): all of them where all fit; else the most important ones while they fit beside "More"; fewer
     * than two: none (collapsed).
     *
     * @param  array<string, float>  $widths  key => width, in importance order
     * @return array{0: list<string>, 1: list<string>, 2: bool}
     */
    public static function fit(array $widths, float $more, float $available): array
    {
        if (array_sum($widths) <= $available + 1) {
            return [array_keys($widths), [], false];
        }
        $used = $more;
        $shown = [];
        foreach ($widths as $key => $w) {
            if ($used + $w > $available + 1) {
                break;
            }
            $used += $w;
            $shown[] = $key;
        }
        if (count($shown) < self::MIN_LINKS) {
            return [[], array_keys($widths), true];
        }

        return [$shown, array_values(array_diff(array_keys($widths), $shown)), false];
    }

    /**
     * The header's links for a page language as container queries (unlayered, so they win over header.css; only
     * until header.js has measured: .is-fitted). Null where the language was not measured.
     *
     * @param  list<array{key: string, label: string}>  $nav
     */
    public static function css(string $locale, array $nav): ?string
    {
        $m = self::measured()['locales'][$locale] ?? null;
        if ($m === null || $nav === []) {
            return null;
        }
        $labels = array_column($nav, 'label', 'key');
        $widths = [];
        foreach (self::priority(array_keys($labels)) as $key) {
            $w = self::width($locale, $key, (string) $labels[$key]);
            if ($w === null) {
                return null;
            }
            $widths[$key] = $w;
        }
        $fixed = (float) $m['start'] + 2 * (float) $m['gap'] + (float) $m['lang'];
        $more = (float) $m['more']['width'];

        // Every header width from 768 px: which keys are in "More", whether "More" shows, whether the links collapse.
        $hidden = array_fill_keys(array_keys($widths), []);
        $moreOn = [];
        $collapsed = [];
        for ($w = self::NAV_FROM; $w <= self::SCAN_TO; $w++) {
            [, $over, $none] = self::fit($widths, $more, self::content($w) - $fixed);
            foreach ($over as $key) {
                $hidden[$key][] = $w;
            }
            if ($none) {
                $collapsed[] = $w;
            } elseif ($over !== []) {
                $moreOn[] = $w;
            }
        }

        $sel = '.d2-header[data-d2-header]:not(.is-fitted,.is-measuring)';
        $rules = [];
        foreach ($hidden as $key => $ws) {
            if (($q = self::query($ws)) !== null) {
                $rules[] = "@container d2-header {$q}{{$sel} [data-nav-key=\"{$key}\"]{display:none}{$sel} [data-more-key=\"{$key}\"]{display:block}"
                    ."{$sel} .d2-nav__more:has([data-more-key=\"{$key}\"]>[aria-current]){--more-current:1}"
                    ."{$sel} .d2-nav__more:has([data-more-key=\"{$key}\"]>[aria-current]) .d2-nav__more-toggle{color:var(--on-dark)}}";
            }
        }
        if (($q = self::query($moreOn)) !== null) {
            $rules[] = "@container d2-header {$q}{{$sel} .d2-nav__more{display:flex}}";
        }
        if (($q = self::query($collapsed)) !== null) {
            $rules[] = "@container d2-header {$q}{{$sel} .d2-nav{display:none}{$sel} .d2-header__menu--end{display:inline-flex}}";
        }

        return implode('', $rules);
    }

    /**
     * Header widths (integers, ascending) as one container query: runs of widths become ranges; a run reaching
     * SCAN_TO is open-ended, one starting at NAV_FROM starts at 0 (the links are hidden there anyway).
     *
     * @param  list<int>  $widths
     */
    private static function query(array $widths): ?string
    {
        if ($widths === []) {
            return null;
        }
        $runs = [];
        $start = $prev = $widths[0];
        foreach (array_slice($widths, 1) as $w) {
            if ($w !== $prev + 1) {
                $runs[] = [$start, $prev];
                $start = $w;
            }
            $prev = $w;
        }
        $runs[] = [$start, $prev];

        $parts = [];
        foreach ($runs as [$a, $b]) {
            $from = $a <= self::NAV_FROM ? null : "(width >= {$a}px)";
            $to = $b >= self::SCAN_TO ? null : '(width < '.($b + 1).'px)';
            $parts[] = match (true) {
                $from === null && $to === null => '(width >= 0px)',
                $from === null => $to,
                $to === null => $from,
                default => "({$from} and {$to})",
            };
        }

        return implode(' or ', $parts);
    }
}
