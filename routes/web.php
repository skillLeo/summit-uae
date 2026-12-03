<?php

use App\Content\Cms\Editing\Slugs;
use App\Design\D2\Calculators;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\CalculatorsController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PagePreviewController;
use App\Http\Controllers\SiteController;
use App\Http\Middleware\EnsureConsultationForm;
use App\Http\Middleware\EnsureTrailingSlash;
use App\Http\Middleware\SetLocale;
use App\Support\Blog;
use App\Support\LegacyAddresses;
use App\Support\SiteUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// The published slugs of the CMS (pages, practice areas) decide the addresses below (App\Content\Cms\Editing\Slugs; brief
// §8.3). While they equal config/summit.php, which they do after the import, nothing changes.
Slugs::apply();

// Root: a 301 to the default language's home page, /en/ (client PDF item 29). No chooser page any more.
Route::get('/', [SiteController::class, 'root'])->name('root');
Route::get('/sitemap.xml', [SiteController::class, 'sitemap'])->name('sitemap');
// Production rules or the test site's (client PDF item 24); replaces the static public/robots.txt.
Route::get('/robots.txt', [SiteController::class, 'robots'])->name('robots');

// The old static summitlegaluae.com (before the launch) served every page also as …/index.html (200), and an icon at
// /favicon-192.png. Old links and bookmarks to them keep working with a 301 to the page's folder address (the new
// site's address of the same page) and to the current icon. Root-relative targets (SiteUrl::redirectTarget). The other
// old addresses (/en/…, /ar/…, /ru/…) are the new site's own: see tests/Feature/LegacyUrlsTest.php and
// docs/launch/production-launch-checklist.md.
Route::get('{legacyIndex}', function (string $legacyIndex) {
    $folder = substr($legacyIndex, 0, -strlen('index.html'));
    // A removed practice area's old file goes straight to that area's own target (one hop, its temporary 302).
    foreach ((array) config('summit.retired_services') as $retired) {
        if (preg_match('#^([a-z]{2})/practice-areas/'.preg_quote((string) $retired['slug'], '#').'/$#', $folder, $m) === 1) {
            return new RedirectResponse(SiteUrl::pagePath((string) $retired['to'], $m[1]), 302);
        }
    }

    return new RedirectResponse(SiteUrl::redirectTarget($folder === '' ? config('summit.default_locale', 'en').'/' : $folder), 301);
})->where('legacyIndex', '(?:[a-z0-9-]+/)*index\\.html');
Route::get('/favicon-192.png', fn () => new RedirectResponse(SiteUrl::redirectTarget('icons/icon-192.png'), 301));

Route::prefix('{locale}')
    ->where(['locale' => implode('|', array_keys(config('summit.locales')))])
    ->middleware([SetLocale::class])
    ->group(function () {
        Route::middleware(EnsureTrailingSlash::class)->group(function () {
            Route::get('/', HomeController::class)->name('home');
            Route::get('styleguide/', [SiteController::class, 'styleguide'])->name('styleguide');
            Route::get('offline/', [SiteController::class, 'offline'])->name('offline');

            // Registered P02–P08, L01, L02 and S01–S11 routes. Templates arrive in Phase 2;
            // until then each renders an honest, noindex preview of its approved H1 and intro.
            foreach (config('summit.pages') as $code => $page) {
                if ($code !== 'P01') {
                    Route::get($page['path'], [PagePreviewController::class, 'page'])
                        ->defaults('code', $code)
                        ->name($page['route']);
                }
            }
            Route::get('practice-areas/{service}/', [PagePreviewController::class, 'service'])
                ->whereIn('service', array_values(config('summit.services')))
                ->name('service');
            // A practice area taken off the site (Legal Translation, client PDF item 9, owner decision): a temporary 302 to
            // its page in the same language (Practice Areas). Once Powers of Attorney is live: a 301 to that page
            // (config summit.retired_services 'to', and the status here and in App\Support\LegacyAddresses).
            foreach ((array) config('summit.retired_services') as $code => $retired) {
                // (SetLocale has set the page language and taken {locale} out of the route parameters)
                Route::get('practice-areas/'.$retired['slug'].'/', fn () => redirect()->away(SiteUrl::target((string) $retired['to']), 302))
                    ->name('retired-service.'.$code);
            }

            // Design 2 only (brief 2.1 §5.1): the calculators page. Design 1 has none and is sent to its home page;
            // noindex and out of the sitemap while its copy is pending client approval.
            Route::get(Calculators::PATH, CalculatorsController::class)->name('calculators');

            // The blog (client, 2026-12-03; App\Support\Blog): 404 in a language without a published post.
            Route::get(Blog::PATH, [BlogController::class, 'index'])->name('blog');
            Route::get(Blog::PATH.'page/{page}/', [BlogController::class, 'page'])->where('page', '[0-9]+')->name('blog.page');
            Route::get(Blog::PATH.'category/{category}/', [BlogController::class, 'category'])->where('category', '[a-z0-9-]+')->name('blog.category');
            Route::get(Blog::PATH.'category/{category}/page/{page}/', [BlogController::class, 'categoryPage'])->where(['category' => '[a-z0-9-]+', 'page' => '[0-9]+'])->name('blog.category.page');
            Route::get(Blog::PATH.'{slug}/', [BlogController::class, 'post'])->where('slug', '(?!page$|category$)[a-z0-9]+(?:-[a-z0-9]+)*')->name('blog.post');
        });
        Route::get(Blog::PATH.'feed.xml', [BlogController::class, 'feed'])->name('blog.feed');

        Route::get('manifest.webmanifest', [SiteController::class, 'manifest'])->name('manifest');
        // The consultation form's endpoint: 404 while the form is off (WhatsApp only, client PDF item 7).
        Route::post('enquiries', [EnquiryController::class, 'store'])->middleware(EnsureConsultationForm::class)->name('enquiries.store');
    });

// Any other old address (client feedback 2026-12-03): a page without its language, another name of a page, a page
// written as a file, the old logo files: a 301 to the page (App\Support\LegacyAddresses). Everything else: the 404 page.
Route::fallback(function (Request $request) {
    $to = $request->isMethodSafe() ? LegacyAddresses::target($request->path()) : null;
    abort_if($to === null, 404);

    return new RedirectResponse($to.(($q = $request->getQueryString()) ? '?'.$q : ''), LegacyAddresses::status($request->path()));
});
