<?php

namespace App\Design\D2;

use App\Support\Blog;
use App\Support\SitePages;
use App\Support\SiteUrl;

/** Shared data for the Design 2 shell (header pill, menu sheet, footer). */
final class Shell
{
    /**
     * A navigation menu of the CMS (content()->menu(): primary, actions, tabbar, footer_resources, footer_useful,
     * footer_contact …) as the shell renders it: key (the navCurrent key of options.nav), label, href, the sheet it opens
     * on phones (options.sheet), whether it opens the mega menu (options.mega), new_tab, link_key, the channel
     * (options.channel: TEL, WA01, EMAIL) and, for a record target, the record.
     *
     * @return list<array{key: string, label: string, href: string, sheet: string|null, mega: bool, new_tab: bool, link_key: string|null, channel: string|null, record: array<string, mixed>|null}>
     */
    public static function nav(string $menu): array
    {
        return self::withBlog($menu, array_map(fn (array $item) => [
            'key' => (string) ($item['options']['nav'] ?? $item['link_key'] ?? ''),
            'label' => (string) $item['label'],
            'href' => $item['href'],
            'sheet' => isset($item['options']['sheet']) ? (string) $item['options']['sheet'] : null,
            'mega' => (bool) ($item['options']['mega'] ?? false),
            'new_tab' => $item['new_tab'],
            'link_key' => $item['link_key'],
            'channel' => isset($item['options']['channel']) ? (string) $item['options']['channel'] : null,
            'record' => $item['record'],
        ], content()->menu($menu)));
    }

    /**
     * The blog's link (client, 2026-12-03), only while the blog exists in the page language (App\Support\Blog): in the
     * primary navigation after the item config('summit.blog.nav_after') names (its nav key: "resources", next to Legal
     * Resources, by default; "contact" puts it last), and last in the footer's Legal Resources list.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private static function withBlog(string $menu, array $items): array
    {
        if (! in_array($menu, ['primary', 'footer_resources'], true) || ! Blog::visible()) {
            return $items;
        }
        $blog = ['key' => 'blog', 'label' => d2p('blog.nav'), 'href' => SiteUrl::abs(Blog::indexPath()), 'sheet' => null, 'mega' => false,
            'new_tab' => false, 'link_key' => 'blog', 'channel' => null, 'record' => null];
        $after = $menu === 'primary' ? (string) config('summit.blog.nav_after', 'resources') : '';
        $index = null;
        foreach ($items as $i => $item) {
            if ($item['key'] === $after) {
                $index = $i + 1;
            }
        }
        array_splice($items, $index ?? count($items), 0, [$blog]);

        return $items;
    }

    /**
     * The practice-area records a menu lists (mega: the mega menu and the services sheet; footer_practice), in the
     * menu's order.
     *
     * @return list<array<string, mixed>>
     */
    public static function practiceAreas(string $menu): array
    {
        $out = [];
        foreach (content()->menu($menu) as $item) {
            if ($item['record'] !== null && preg_match('/^S\d{2}$/', (string) $item['target']) === 1) {
                $out[] = $item['record'];
            }
        }

        return $out;
    }

    /**
     * The same page in each language (query kept; the #hash is added in the browser by
     * resources/js/d2/modules/lang-switch.js, which also writes the summit_lang cookie like Design 1).
     * On error pages every language links to its home page (Design 1 review C1/C7: never echo a
     * missing URL or its query string).
     *
     * @return list<array{code: string, href: string, label: string, current: bool, dir: string}>
     */
    public static function languageLinks(?string $pageKey = null): array
    {
        $request = request();
        $current = app()->getLocale();
        $isError = $pageKey === 'error' || app()->bound('summit.error_page');
        $path = $request->getPathInfo();
        $query = $request->getQueryString();

        $out = [];
        // A page that exists in some languages only (a blog post): the others link to their blog (or home page).
        $entry = $isError ? null : SitePages::current();
        foreach (config('summit.locales') as $code => $meta) {
            $missing = $entry !== null && in_array($entry['type'], ['blog', 'post'], true) && ! in_array($code, $entry['locales'], true);
            $href = $missing
                ? SiteUrl::abs(Blog::visible($code) ? Blog::indexPath($code) : '/'.$code.'/')
                : ($isError
                ? SiteUrl::home($code)
                : SiteUrl::abs(SiteUrl::swapLocale($path, $code)).($query ? '?'.$query : ''));
            $out[] = [
                'code' => $code,
                'href' => $href,
                'label' => ui('lang.'.$code, $code),
                'current' => $code === $current,
                'dir' => $meta['dir'],
            ];
        }

        return $out;
    }
}
