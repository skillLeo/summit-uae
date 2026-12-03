<?php

namespace App\Support;

/**
 * Old addresses that are not the new site's own (client feedback, 2026-12-03: no old address may answer 404). Runs as
 * the last route (routes/web.php, Route::fallback), so it can never shadow a page: it only answers what would have
 * been a 404, and only for the shapes below; anything else stays a 404 (no "send everything home": Google treats that
 * as a soft 404).
 *
 *   - a page without its language prefix (/about/, /privacy-policy, /practice-areas/labor-law/) → the English page;
 *   - the usual other names of a page (privacy, cookies, terms, disclaimer, legal-notice, faqs, contact-us, about-us,
 *     services …) → that page in the same language;
 *   - a page written as a file (about.html, …/index.html, index.php) → the page;
 *   - the old site's logo files (/assets/logo.png, /assets/logo/logo.png) → the current logo.
 * One 301 (a removed practice area's addresses: its temporary 302), root-relative (SiteUrl::redirectTarget), to the
 * final address: never a chain.
 */
final class LegacyAddresses
{
    /** Other names → the page's code (config summit.pages). */
    public const ALIASES = [
        '' => 'P01', 'home' => 'P01', 'index' => 'P01',
        'practice-areas' => 'P02', 'practice-area' => 'P02', 'services' => 'P02', 'our-services' => 'P02',
        'resources' => 'P03', 'legal-resources' => 'P03', 'guides' => 'P03',
        'case-studies' => 'P04', 'cases' => 'P04',
        'faq' => 'P05', 'faqs' => 'P05',
        'about' => 'P06', 'about-us' => 'P06', 'team' => 'P06', 'our-team' => 'P06',
        'contact' => 'P07', 'contact-us' => 'P07', 'contacts' => 'P07',
        'legal-disclaimer' => 'P08', 'disclaimer' => 'P08', 'legal-notice' => 'P08', 'legal' => 'P08', 'imprint' => 'P08',
        'privacy-policy' => 'L01', 'privacy' => 'L01', 'privacy-notice' => 'L01', 'cookies' => 'L01', 'cookie-policy' => 'L01',
        'terms-and-conditions' => 'L02', 'terms' => 'L02', 'terms-of-use' => 'L02', 'terms-of-service' => 'L02', 'terms-conditions' => 'L02',
    ];

    /** The old site's logo files → the current logo. */
    public const FILES = [
        'assets/logo.png' => 'images/d2/brand/lockup@2x.png',
        'assets/logo/logo.png' => 'images/d2/brand/lockup@2x.png',
    ];

    /** A removed practice area's addresses are a temporary 302 (owner decision); every other old address a 301. */
    public static function status(string $path): int
    {
        foreach ((array) config('summit.retired_services') as $retired) {
            if (preg_match('#(?:^|/)practice-areas?/'.preg_quote((string) $retired['slug'], '#').'(?:/|\.html?$|$)#', strtolower($path)) === 1) {
                return 302;
            }
        }

        return 301;
    }

    /** The target of an old address (a root-relative path), or null: then it is a 404. */
    public static function target(string $path): ?string
    {
        $path = strtolower(trim(rawurldecode($path), '/'));
        if (isset(self::FILES[$path])) {
            return SiteUrl::redirectTarget(self::FILES[$path]);
        }
        // A page written as a file: about.html, …/index.html, index.php.
        $path = (string) preg_replace('#(?:^|/)index\.(?:html?|php)$|\.html?$#', '', $path);
        $parts = $path === '' ? [] : explode('/', $path);
        $locales = array_keys((array) config('summit.locales'));
        $locale = in_array($parts[0] ?? '', $locales, true) ? array_shift($parts) : (string) config('summit.default_locale', 'en');
        if (count($parts) > 2 || ! preg_match('/^[a-z0-9-]*$/', implode('', $parts))) {
            return null;
        }
        [$first, $second] = [$parts[0] ?? '', $parts[1] ?? null];
        if ($second !== null) {
            // A practice area: its own page, or a removed one's target.
            if (! in_array($first, ['practice-areas', 'practice-area', 'services'], true)) {
                return null;
            }
            if (in_array($second, array_values((array) config('summit.services')), true)) {
                return SiteUrl::redirectTarget($locale.'/'.config('summit.pages.P02.path').$second.'/');
            }
            foreach ((array) config('summit.retired_services') as $retired) {
                if ($retired['slug'] === $second) {
                    return SiteUrl::pagePath((string) $retired['to'], $locale);
                }
            }

            return null;
        }
        $code = self::ALIASES[$first] ?? null;

        return $code === null ? null : SiteUrl::pagePath($code, $locale);
    }
}
