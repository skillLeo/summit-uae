<?php

namespace App\Support;

use App\Content\Cms\Status;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The site's public, indexable pages (client PDF items 21-23): the one list that decides which pages carry a canonical
 * URL and hreflang links, and which the sitemap lists.
 *
 *   - the home page (P01) and every registered page of config('summit.pages') (P02-P08, L01, L02) whose published CMS
 *     record exists;
 *   - every published practice area (content()->services(), in the approved order) that has a route slug
 *     (config('summit.services'), filled from the published slugs by App\Content\Cms\Editing\Slugs). A practice area
 *     that is unpublished or removed (Legal Translation, owner decision 6) drops out by itself: nothing is hard-coded.
 *
 * Never listed: the 404 page (U01), the calculators (pending copy), the styleguide, the offline page, the admin and
 * the signed previews. A page exists in a language when that language is on (Settings, Languages) and the record has
 * its H1 (or title) in that language; hreflang links and sitemap entries only name those languages.
 */
final class SitePages
{
    /**
     * Every current page in site order: the home page, Practice Areas and its practice areas, then the other pages. The
     * path is relative to the language ("" for the home page, "practice-areas/labor-law/" …).
     *
     * @return list<array{key: string, type: 'page'|'service'|'blog'|'post', code: string, path: string, locales: list<string>}>
     */
    public static function all(): array
    {
        $pages = [];
        $services = self::services();
        foreach (array_merge(['P01' => ['path' => '']], (array) config('summit.pages')) as $code => $page) {
            $entry = self::page((string) $code);
            if ($entry !== null) {
                $pages[] = $entry;
            }
            if ($code === 'P02') {
                array_push($pages, ...$services);
            }
            if ($code === 'P03') {
                array_push($pages, ...self::blog());
            }
        }

        return $pages;
    }

    /**
     * The sitemap's <lastmod> per page key (W3C date, Y-m-d): the newest edit of the page's own record and, for a page
     * that lists other records, of the records it lists (home: every dataset; Practice Areas: the practice areas;
     * Legal Resources: the guides; Case Studies; FAQs). A page without a stored record has none.
     *
     * @return array<string, string>
     */
    public static function lastModified(): array
    {
        return rescue(function (): array {
            $max = fn (string $table, ?string $code = null) => Schema::hasTable($table)
                ? DB::table($table)->when($code !== null, fn ($q) => $q->where('code', $code))->max('updated_at')
                : null;
            $lists = [
                'P01' => ['services', 'guides', 'guide_categories', 'case_studies', 'faqs', 'faq_categories', 'team_members'],
                'P02' => ['services'],
                'P03' => ['guides', 'guide_categories'],
                'P04' => ['case_studies'],
                'P05' => ['faqs', 'faq_categories'],
                'P06' => ['team_members'],
            ];
            $dates = [];
            foreach (self::all() as $page) {
                if (in_array($page['type'], ['blog', 'post'], true)) {
                    $date = $page['type'] === 'blog' ? Blog::lastModified() : (Blog::post(substr($page['key'], 5), config('summit.default_locale')) ?? Blog::post(substr($page['key'], 5), $page['locales'][0]))['modified'] ?? null;
                    if ($date !== null) {
                        $dates[$page['key']] = $date;
                    }

                    continue;
                }
                $stamps = [$max($page['type'] === 'service' ? 'services' : 'pages', $page['code'])];
                foreach ($lists[$page['code']] ?? [] as $table) {
                    $stamps[] = $max($table);
                }
                $stamps = array_filter($stamps);
                if ($stamps !== []) {
                    $dates[$page['key']] = Carbon::parse(max($stamps))->toDateString();
                }
            }

            return $dates;
        }, [], report: false);
    }

    /** @return array{key: string, type: 'page', code: string, path: string, locales: list<string>}|null */
    public static function page(string $code): ?array
    {
        $path = $code === 'P01' ? '' : config("summit.pages.{$code}.path");
        if (! is_string($path)) {
            return null;
        }
        $locales = self::localesWith(fn (string $locale) => content()->page($code, $locale)['h1'] ?? null);

        return $locales === [] ? null : ['key' => $code, 'type' => 'page', 'code' => $code, 'path' => $path, 'locales' => $locales];
    }

    /** @return array{key: string, type: 'service', code: string, path: string, locales: list<string>}|null */
    public static function service(string $code): ?array
    {
        $slug = config("summit.services.{$code}");
        $hub = config('summit.pages.P02.path');
        if (! is_string($slug) || ! is_string($hub)) {
            return null;
        }
        $locales = self::localesWith(function (string $locale) use ($code) {
            $record = content()->service($code, $locale);

            return $record === null ? null : ($record['h1'] ?? $record['title'] ?? null);
        });

        return $locales === [] ? null : ['key' => $code, 'type' => 'service', 'code' => $code, 'path' => $hub.$slug.'/', 'locales' => $locales];
    }

    /** @return list<array{key: string, type: 'service', code: string, path: string, locales: list<string>}> */
    public static function services(): array
    {
        $out = [];
        foreach (content()->services(config('summit.default_locale')) as $record) {
            $entry = isset($record['code']) ? self::service((string) $record['code']) : null;
            if ($entry !== null) {
                $out[] = $entry;
            }
        }

        return $out;
    }

    /**
     * The registry entry of the page this request renders (by route: home, a registered page code, a service slug),
     * or null for anything else (404, calculators, styleguide, offline …).
     *
     * @return array{key: string, type: 'page'|'service', code: string, path: string, locales: list<string>}|null
     */
    public static function current(): ?array
    {
        $route = request()->route();
        if ($route === null) {
            return null;
        }
        if ($route->getName() === 'home') {
            return self::page('P01');
        }
        $slug = $route->parameter('service');
        if (is_string($slug)) {
            $code = array_search($slug, (array) config('summit.services'), true);

            return is_string($code) ? self::service($code) : null;
        }
        $name = (string) $route->getName();
        if ($name === 'blog.post') {
            $post = (string) $route->parameter('slug');
            $locales = Blog::localesOf($post);

            return $locales === [] ? null : ['key' => 'post:'.$post, 'type' => 'post', 'code' => $post, 'path' => Blog::PATH.$post.'/', 'locales' => $locales];
        }
        if (str_starts_with($name, 'blog')) {
            $locales = Blog::locales();

            return $locales === [] ? null : ['key' => 'blog', 'type' => 'blog', 'code' => 'blog', 'path' => Blog::PATH, 'locales' => $locales];
        }
        $code = $route->defaults['code'] ?? null;

        return is_string($code) && config("summit.pages.{$code}") !== null ? self::page($code) : null;
    }

    /**
     * The page's own social image (the published record's og_image column: a Media Library uuid set on its SEO panel),
     * or null. Read from the table: the content snapshot does not carry it.
     */
    public static function socialImage(?array $entry): ?string
    {
        if ($entry === null || in_array($entry['type'], ['blog', 'post'], true)) {
            return $entry !== null && $entry['type'] === 'post' ? (Blog::post($entry['code'])['og_image'] ?? null) : null;
        }
        try {
            $value = DB::table($entry['type'] === 'service' ? 'services' : 'pages')
                ->where('code', $entry['code'])->where('status', Status::PUBLISHED)->whereNull('deleted_at')
                ->value('og_image');
        } catch (Throwable) {
            return null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * The blog's list and its posts, in the languages each exists in (none while no post is published).
     *
     * @return list<array{key: string, type: 'blog'|'post', code: string, path: string, locales: list<string>}>
     */
    public static function blog(): array
    {
        $locales = Blog::locales();
        if ($locales === []) {
            return [];
        }
        $out = [['key' => 'blog', 'type' => 'blog', 'code' => 'blog', 'path' => Blog::PATH, 'locales' => $locales]];
        $seen = [];
        foreach ($locales as $locale) {
            foreach (Blog::posts($locale) as $post) {
                if (! isset($seen[$post['slug']])) {
                    $seen[$post['slug']] = true;
                    $out[] = ['key' => 'post:'.$post['slug'], 'type' => 'post', 'code' => $post['slug'], 'path' => Blog::PATH.$post['slug'].'/', 'locales' => Blog::localesOf($post['slug'])];
                }
            }
        }

        return $out;
    }

    /** Whether the page exists in this language (its address may be indexed and linked as an alternate). */
    public static function existsIn(?array $entry, string $locale): bool
    {
        return $entry !== null && in_array($locale, $entry['locales'], true);
    }

    /**
     * The enabled languages (config('summit.locales'), after App\Support\Languages) for which $text returns a real text.
     *
     * @param  callable(string): mixed  $text
     * @return list<string>
     */
    private static function localesWith(callable $text): array
    {
        $locales = [];
        foreach (array_keys((array) config('summit.locales')) as $locale) {
            $value = $text((string) $locale);
            if (is_string($value) && trim($value) !== '' && ! str_starts_with(trim($value), '⟦')) {
                $locales[] = (string) $locale;
            }
        }

        return $locales;
    }
}
