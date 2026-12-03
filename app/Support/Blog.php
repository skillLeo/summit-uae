<?php

namespace App\Support;

use App\Content\Cms\ContentCache;
use App\Content\Cms\Editing\RichText;
use App\Content\Cms\MediaFiles;
use App\Content\Cms\Status;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The blog (client, 2026-12-03): the published posts and categories as the public site reads them, per language, cached
 * under the content cache version (any saved post or category replaces it: HasCmsFields).
 *
 *   /{locale}/blog/                the list: the featured post, then a grid, a category filter (?category=slug) and
 *                                  pages (?page=2) of PER_PAGE
 *   /{locale}/blog/{slug}/         a post
 *   /{locale}/blog/feed.xml        RSS 2.0 of the language's posts
 * A post exists in a language that has its title and body; a language without any post has no blog at all (its
 * addresses answer 404 and the menu has no Blog link), so the site never shows an empty blog. A signed preview of a
 * draft (Preview::overlay()) shows that post as if published.
 */
final class Blog
{
    public const PATH = 'blog/';

    public const PER_PAGE = 9;

    public const TIMEZONE = 'Asia/Dubai';

    /** Words per minute for the reading time (Arabic and Russian read a little slower per word). */
    private const WPM = ['en' => 220, 'ar' => 180, 'ru' => 180];

    public static function indexPath(?string $locale = null): string
    {
        return '/'.($locale ?? app()->getLocale()).'/'.self::PATH;
    }

    public static function postPath(string $slug, ?string $locale = null): string
    {
        return self::indexPath($locale).$slug.'/';
    }

    /** Whether the blog exists in this language: at least one published post is written in it. */
    public static function visible(?string $locale = null): bool
    {
        return self::posts($locale) !== [];
    }

    /**
     * The published posts written in a language, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function posts(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        if (! array_key_exists($locale, (array) config('summit.locales'))) {
            return [];
        }
        $all = content()->previewing() ? self::build() : Cache::rememberForever(ContentCache::key('blog'), fn () => self::build());
        $out = [];
        foreach ($all['posts'] as $post) {
            $local = self::localise($post, $locale, $all['categories']);
            if ($local !== null) {
                $out[] = $local;
            }
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    public static function post(string $slug, ?string $locale = null): ?array
    {
        foreach (self::posts($locale) as $post) {
            if ($post['slug'] === $slug) {
                return $post;
            }
        }

        return null;
    }

    /**
     * The categories that have a post in this language, in their order.
     *
     * @return list<array{code: string, slug: string, name: string, count: int}>
     */
    public static function categories(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $posts = self::posts($locale);
        $all = content()->previewing() ? self::build() : Cache::rememberForever(ContentCache::key('blog'), fn () => self::build());
        $out = [];
        foreach ($all['categories'] as $code => $category) {
            $count = count(array_filter($posts, fn ($p) => $p['category'] === $code));
            $name = self::text($category['name'] ?? null, $locale);
            if ($count > 0 && $name !== '') {
                $out[] = ['code' => $code, 'slug' => (string) $category['slug'], 'name' => $name, 'count' => $count];
            }
        }

        return $out;
    }

    /** The languages a post exists in. @return list<string> */
    public static function localesOf(string $slug): array
    {
        return array_values(array_filter(array_keys((array) config('summit.locales')), fn ($l) => self::post($slug, (string) $l) !== null));
    }

    /** The languages the blog exists in. @return list<string> */
    public static function locales(): array
    {
        return array_values(array_filter(array_keys((array) config('summit.locales')), fn ($l) => self::visible((string) $l)));
    }

    /**
     * Posts related to one: the same practice area, then the same category, then the newest.
     *
     * @return list<array<string, mixed>>
     */
    public static function related(array $post, int $limit = 3): array
    {
        $others = array_values(array_filter(self::posts($post['locale']), fn ($p) => $p['code'] !== $post['code']));
        $score = fn (array $p) => ($post['practice_area'] !== null && $p['practice_area'] === $post['practice_area'] ? 2 : 0)
            + ($post['category'] !== null && $p['category'] === $post['category'] ? 1 : 0);
        usort($others, fn ($a, $b) => [$score($b), $b['date']] <=> [$score($a), $a['date']]);

        return array_slice($others, 0, $limit);
    }

    /** The newest change of the blog (sitemap lastmod of the list), Y-m-d. */
    public static function lastModified(): ?string
    {
        $dates = array_filter(array_map(fn ($p) => $p['modified'], self::posts(config('summit.default_locale')) ?: []));

        return $dates === [] ? null : max($dates);
    }

    // ------------------------------------------------------------------ building

    /** @return array{posts: list<array<string, mixed>>, categories: array<string, array<string, mixed>>} */
    private static function build(): array
    {
        try {
            if (! Schema::hasTable('blog_posts')) {
                return ['posts' => [], 'categories' => []];
            }
            $categories = self::rows('blog_categories');
            $posts = self::rows('blog_posts');
        } catch (Throwable) {
            return ['posts' => [], 'categories' => []];
        }
        $cats = [];
        usort($categories, fn ($a, $b) => [(int) ($a['position'] ?? 0), $a['code']] <=> [(int) ($b['position'] ?? 0), $b['code']]);
        foreach ($categories as $row) {
            $cats[(string) $row['code']] = $row;
        }
        foreach ($posts as &$row) {
            $row['category'] = isset($cats[(string) ($row['category'] ?? '')]) ? (string) $row['category'] : null;
        }
        unset($row);
        usort($posts, fn ($a, $b) => [self::date($b), $b['code']] <=> [self::date($a), $a['code']]);

        return ['posts' => $posts, 'categories' => $cats];
    }

    /**
     * Published rows of a table with their JSON columns decoded; a signed preview's draft row replaces (or joins) them.
     *
     * @return list<array<string, mixed>>
     */
    private static function rows(string $table): array
    {
        $rows = [];
        foreach (DB::table($table)->where('status', Status::PUBLISHED)->whereNull('deleted_at')->get() as $row) {
            $rows[(string) $row->code] = (array) $row;
        }
        foreach (content()->overlayRows($table) ?? [] as $row) {
            $rows[(string) $row['code']] = $row;
        }
        $out = [];
        foreach ($rows as $row) {
            foreach (['title', 'excerpt', 'body', 'cover_alt', 'tags', 'seo_title', 'meta_description', 'name', 'description'] as $column) {
                if (array_key_exists($column, $row) && is_string($row[$column])) {
                    $row[$column] = json_decode($row[$column], true);
                }
            }
            $out[] = $row;
        }

        return $out;
    }

    private static function date(array $row): string
    {
        $date = $row['date'] ?? null ?: ($row['published_at'] ?? null) ?: ($row['created_at'] ?? null);

        return $date ? Carbon::parse($date)->toDateString() : '0000-00-00';
    }

    /**
     * A post in one language, or null when it is not written in it.
     *
     * @param  array<string, array<string, mixed>>  $categories
     * @return array<string, mixed>|null
     */
    private static function localise(array $row, string $locale, array $categories): ?array
    {
        $title = self::text($row['title'] ?? null, $locale);
        $body = RichText::clean(self::text($row['body'] ?? null, $locale));
        if ($title === '' || trim(strip_tags($body)) === '' || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string) ($row['slug'] ?? ''))) {
            return null;
        }
        $words = count(preg_split('/\s+/u', trim(strip_tags(str_replace('<', ' <', $body)))) ?: []);
        $category = $row['category'] !== null ? $categories[$row['category']] ?? null : null;
        $tags = $row['tags'][$locale] ?? [];
        $cover = is_string($row['cover_image'] ?? null) && $row['cover_image'] !== '' ? $row['cover_image'] : null;
        $updated = $row['updated_at'] ?? null;

        return [
            'code' => (string) $row['code'],
            'slug' => (string) $row['slug'],
            'locale' => $locale,
            'title' => $title,
            'excerpt' => self::text($row['excerpt'] ?? null, $locale),
            'body' => $body,
            'words' => $words,
            'minutes' => max(1, (int) ceil($words / (self::WPM[$locale] ?? 200))),
            'date' => self::date($row),
            'modified' => $updated ? max(self::date($row), Carbon::parse($updated)->toDateString()) : self::date($row),
            'featured' => (bool) ($row['featured'] ?? false),
            'category' => $row['category'],
            'category_slug' => $category['slug'] ?? null,
            'category_name' => $category !== null ? self::text($category['name'] ?? null, $locale) : '',
            'practice_area' => is_string($row['practice_area'] ?? null) && config('summit.services.'.$row['practice_area']) !== null ? $row['practice_area'] : null,
            'tags' => array_values(array_filter(array_map(fn ($t) => trim((string) $t), is_array($tags) ? $tags : []), fn ($t) => $t !== '')),
            'cover' => $cover,
            'cover_alt' => self::text($row['cover_alt'] ?? null, $locale) ?: ($cover !== null ? MediaFiles::alt($cover, $locale) : ''),
            'seo_title' => self::text($row['seo_title'] ?? null, $locale),
            'meta_description' => self::text($row['meta_description'] ?? null, $locale),
            'og_image' => is_string($row['og_image'] ?? null) && $row['og_image'] !== '' ? $row['og_image'] : $cover,
            'path' => self::postPath((string) $row['slug'], $locale),
        ];
    }

    private static function text(mixed $value, string $locale): string
    {
        $text = is_array($value) ? ($value[$locale] ?? null) : null;

        return is_string($text) ? trim($text) : '';
    }

    /** A date as the page shows it, in the page language (12 March 2027, ١٢ مارس ٢٠٢٧ …). */
    public static function displayDate(string $date, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return Carbon::parse($date)->locale($locale)->translatedFormat('j F Y');
    }
}
