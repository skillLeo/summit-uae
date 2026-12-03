<?php

namespace App\Http\Controllers;

use App\Support\Blog;
use App\Support\Seo;
use App\Support\SiteUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The blog's pages (client, 2026-12-03; App\Support\Blog): the list (its first page, its later pages, a category and its
 * pages: each a real address with its own canonical URL), a post, and the RSS feed of a language. A language without a
 * published post has no blog: every address answers 404 (a signed preview of a draft post still opens that post).
 */
final class BlogController extends Controller
{
    public function index(?string $category = null, ?string $page = null): View|RedirectResponse
    {
        $locale = app()->getLocale();
        abort_unless(Blog::visible($locale), 404);
        $number = $page === null ? 1 : (ctype_digit($page) ? (int) $page : 0);
        abort_if($number < 1, 404);
        if ($page !== null && $number === 1) {
            return new RedirectResponse(SiteUrl::redirectTarget(self::listPath($locale, $category, 1)), 301);
        }

        $categories = Blog::categories($locale);
        $current = null;
        if ($category !== null) {
            $current = collect($categories)->firstWhere('slug', $category);
            abort_if($current === null, 404);
        }
        $posts = Blog::posts($locale);
        if ($current !== null) {
            $posts = array_values(array_filter($posts, fn ($p) => $p['category'] === $current['code']));
        }
        // The first page of the whole list opens with the featured post (the newest marked featured, else the newest).
        $featured = null;
        if ($current === null) {
            $featured = collect($posts)->firstWhere('featured', true) ?? ($posts[0] ?? null);
            $posts = array_values(array_filter($posts, fn ($p) => $p['code'] !== $featured['code']));
        }
        $pages = max(1, (int) ceil(count($posts) / Blog::PER_PAGE));
        abort_if($number > $pages, 404);
        $grid = array_slice($posts, ($number - 1) * Blog::PER_PAGE, Blog::PER_PAGE);

        $title = $current['name'] ?? d2p('blog.title');
        $seoTitle = ($number > 1 ? d2p('blog.page_title', ['title' => $title, 'page' => $number]) : $title).' | '.ui('brand.name');
        $locales = $current === null
            ? Blog::locales()
            : array_values(array_filter(Blog::locales(), fn ($l) => collect(Blog::categories($l))->contains('slug', $category)));
        $crumbs = [['label' => ui('nav.home'), 'href' => SiteUrl::home()]];
        $crumbs[] = $current === null && $number === 1
            ? ['label' => d2p('blog.title'), 'href' => null]
            : ['label' => d2p('blog.title'), 'href' => SiteUrl::abs(Blog::indexPath())];
        if ($current !== null) {
            $crumbs[] = ['label' => $current['name'], 'href' => $number > 1 ? SiteUrl::abs(self::listPath($locale, $category, 1)) : null];
        }
        if ($number > 1) {
            $crumbs[] = ['label' => d2p('blog.page', ['page' => $number]), 'href' => null];
        }

        return view('d2::blog.index', [
            'seo' => Seo::make($seoTitle, d2p('blog.intro'), true, self::listPath($locale, $category, $number), true, $locales),
            'pageKey' => 'blog',
            'navCurrent' => 'blog',
            'crumbs' => $crumbs,
            'title' => $current['name'] ?? d2p('blog.title'),
            'featured' => $number === 1 ? $featured : null,
            'posts' => $grid,
            'categories' => $categories,
            'category' => $current,
            'page' => $number,
            'pages' => $pages,
            'pageUrl' => fn (int $n) => SiteUrl::abs(self::listPath($locale, $category, $n)),
        ]);
    }

    public function category(string $category): View|RedirectResponse
    {
        return $this->index($category);
    }

    public function categoryPage(string $category, string $page): View|RedirectResponse
    {
        return $this->index($category, $page);
    }

    public function page(string $page): View|RedirectResponse
    {
        return $this->index(null, $page);
    }

    public function post(string $slug): View
    {
        $locale = app()->getLocale();
        $post = Blog::post($slug, $locale);
        abort_if($post === null, 404);
        $title = $post['seo_title'] !== '' ? $post['seo_title'] : $post['title'].' | '.ui('brand.name');
        $seo = Seo::make($title, $post['meta_description'] !== '' ? $post['meta_description'] : ($post['excerpt'] ?: null), true, $post['path'], true, Blog::localesOf($slug), $post['og_image']);
        $seo['og_type'] = 'article';
        $seo['article'] = ['published' => $post['date'], 'modified' => $post['modified'], 'section' => $post['category_name'], 'tags' => $post['tags']];

        return view('d2::blog.post', [
            'seo' => $seo,
            'pageKey' => 'blog',
            'navCurrent' => 'blog',
            'crumbs' => [
                ['label' => ui('nav.home'), 'href' => SiteUrl::home()],
                ['label' => d2p('blog.title'), 'href' => SiteUrl::abs(Blog::indexPath())],
                ['label' => $post['title'], 'href' => null],
            ],
            'post' => $post,
            'related' => Blog::related($post),
        ]);
    }

    public function feed(): Response
    {
        $locale = app()->getLocale();
        abort_unless(Blog::visible($locale), 404);

        return response()
            ->view('d2::blog.feed', ['posts' => array_slice(Blog::posts($locale), 0, 30), 'locale' => $locale])
            ->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }

    /** A list page's path: /en/blog/, /en/blog/page/2/, /en/blog/category/x/, /en/blog/category/x/page/2/. */
    public static function listPath(string $locale, ?string $category, int $page): string
    {
        return Blog::indexPath($locale).($category !== null ? 'category/'.$category.'/' : '').($page > 1 ? 'page/'.$page.'/' : '');
    }
}
