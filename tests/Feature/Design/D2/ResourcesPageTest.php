<?php

namespace Tests\Feature\Design\D2;

use App\Content\Cms\ContentCache;
use App\Content\Cms\CopySource;
use App\Content\Cms\Status;
use App\Design\D2\Prefill;
use App\Models\Content\UiString;
use App\Support\SiteUrl;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Design 2 Legal Knowledge Centre (P03, d2::inner.resources; upgrade spec §7.4 "Guide page", §12 Phase D):
 * the approved page copy, the nine complete guides as anchored sections (the registered anchors of
 * config('summit.guides')), every in-page link resolving, the search controls, the contents, the related
 * service and consultation links, in all three languages.
 */
final class ResourcesPageTest extends TestCase
{
    use RefreshDatabase;

    private const LOCALES = ['en', 'ar', 'ru'];

    /** @var array<string, string> rendered page per locale */
    private array $pages = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
        $this->withoutVite();
    }

    private function html(string $locale): string
    {
        return $this->pages[$locale] ??= $this->get("/{$locale}/resources/")->assertOk()->getContent();
    }

    /** The visible text of a fragment: tags removed, entities decoded, whitespace collapsed. */
    private function text(string $html): string
    {
        $html = (string) preg_replace('#<(script|style|template)\b[^>]*>.*?</\1>#si', ' ', $html);

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
    }

    private function main(string $locale): string
    {
        $html = $this->html($locale);
        $start = strpos($html, '<main');
        $end = strpos($html, '</main>');
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);

        return substr($html, $start, $end - $start);
    }

    /**
     * The guides on the site: config('summit.guides') without the ones taken off it (the client's last fix, 2026-11-30:
     * G08 "How to Check the Accuracy of a Legal Translation" is a hidden draft).
     *
     * @return array<string, string> code => anchor
     */
    private function guides(): array
    {
        return array_filter(config('summit.guides'), fn (string $anchor, string $code) => content()->guide($code) !== null, ARRAY_FILTER_USE_BOTH);
    }

    public function test_the_legal_translation_guide_is_off_the_page_in_every_language(): void
    {
        $this->assertCount(8, $this->guides());
        $this->assertArrayNotHasKey('G08', $this->guides());
        foreach (self::LOCALES as $locale) {
            $html = $this->html($locale);
            foreach (['data-kc-guide="G08"', 'data-kc-card="G08"', 'id="legal-translation"', 'href="#legal-translation"'] as $gone) {
                $this->assertStringNotContainsString($gone, $html, "{$gone} ({$locale})");
            }
        }
        $this->assertStringNotContainsString('Legal Translation', strip_tags($this->html('en')));
        $this->assertStringNotContainsString('الترجمة القانونية', strip_tags($this->html('ar')));
        $this->assertStringNotContainsString('юридического перевода', strip_tags($this->html('ru')));
    }

    private function squash(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** The HTML of a guide's <article> (up to the next guide or the end of the reading layout). */
    private function article(string $locale, string $code): string
    {
        $html = $this->html($locale);
        $at = strpos($html, 'data-kc-guide="'.$code.'"');
        $this->assertNotFalse($at, "guide {$code} is rendered ({$locale})");
        $open = strrpos(substr($html, 0, $at), '<article');
        $next = strpos($html, 'data-kc-guide="', $at + 20);
        $end = $next !== false ? strrpos(substr($html, 0, $next), '<article') : strpos($html, '</main>', $at);

        return substr($html, $open, $end - $open);
    }

    /** @return list<string> every approved string of a guide body (titles, blocks, lists, Q&A, links) */
    private function strings(mixed $value): array
    {
        $out = [];
        if (is_string($value)) {
            return trim($value) !== '' ? [$value] : [];
        }
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if (in_array($key, ['type', 'target', 'url', 'ref', 'id'], true)) {
                    continue;
                }
                array_push($out, ...$this->strings($item));
            }
        }

        return $out;
    }

    public function test_page_renders_the_approved_head_once_per_language(): void
    {
        foreach (self::LOCALES as $locale) {
            $html = $this->html($locale);
            $page = content()->page('P03', $locale);
            $this->assertStringContainsString('data-design="2"', $html, $locale);
            $this->assertSame(1, substr_count($html, '<h1'), "one H1 ({$locale})");
            $this->assertMatchesRegularExpression('/<h1[^>]* id="knowledge-top"/', $html, "the H1 is the #knowledge-top target ({$locale})");
            $main = $this->text($this->main($locale));
            foreach ([$page['h1'], $page['content']['lead'], $page['content']['intro'], $page['content']['how_to']['heading'], ...$page['content']['how_to']['items'], $page['content']['find']['heading'], $page['content']['directory']['heading'], $page['content']['faq_services']['heading'], $page['content']['faq_services']['text'], $page['content']['consultation']['heading'], $page['content']['consultation']['text'], $page['content']['consultation']['notice'], $page['content']['scope']['heading'], ...$page['content']['scope']['paragraphs']] as $string) {
                $this->assertStringContainsString($this->squash($string), $main, "approved P03 copy is shown ({$locale}): ".mb_substr($string, 0, 50));
            }
            $this->assertStringNotContainsString(' style="', $this->main($locale), "no inline style attributes (CSP) ({$locale})");
        }
    }

    public function test_every_guide_is_a_complete_anchored_section_in_the_approved_order(): void
    {
        foreach (self::LOCALES as $locale) {
            $html = $this->html($locale);
            $positions = [];
            foreach ($this->guides() as $code => $anchor) {
                $guide = content()->guide($code, $locale);
                $this->assertSame($anchor, $guide['anchor']);
                $this->assertSame(1, preg_match_all('/<h2[^>]* id="'.preg_quote($anchor, '/').'"/', $html), "#{$anchor} is the H2 of {$code} ({$locale})");
                $article = $this->text($this->article($locale, $code));
                foreach ($this->strings($guide['body']) as $string) {
                    $this->assertStringContainsString($this->squash($string), $article, "{$code} ({$locale}) shows: ".mb_substr($string, 0, 60));
                }
                $positions[] = strpos($html, 'id="'.$anchor.'"');
            }
            $sorted = $positions;
            sort($sorted);
            $this->assertSame($sorted, $positions, "G01 … G09 in the approved order ({$locale})");
        }
    }

    public function test_guide_parts_follow_the_heading_order(): void
    {
        foreach (self::LOCALES as $locale) {
            preg_match_all('/<h([1-6])\b/', $this->main($locale), $m);
            $previous = 1;
            foreach (array_map('intval', $m[1]) as $i => $level) {
                if ($i === 0) {
                    $this->assertSame(1, $level, "the main content starts with the H1 ({$locale})");

                    continue;
                }
                $this->assertLessThanOrEqual($previous + 1, $level, "no heading level is skipped ({$locale}, heading {$i})");
                $previous = $level;
            }
            $article = $this->article($locale, 'G01');
            $this->assertMatchesRegularExpression('/<h4[^>]*>/', $article, "the guide's FAQ questions are H4 ({$locale})");
        }
    }

    public function test_every_in_page_link_has_a_target_and_the_cards_and_contents_link_to_the_guides(): void
    {
        foreach (self::LOCALES as $locale) {
            $html = $this->html($locale);
            preg_match_all('/\sid="([^"]+)"/', $html, $ids);
            $ids = array_flip($ids[1]);
            preg_match_all('/\shref="#([^"]+)"/', $html, $links);
            $this->assertNotEmpty($links[1]);
            foreach (array_unique($links[1]) as $fragment) {
                $this->assertArrayHasKey($fragment, $ids, "#{$fragment} exists on the page ({$locale})");
            }
            foreach ($this->guides() as $code => $anchor) {
                $this->assertMatchesRegularExpression('/data-kc-card="'.$code.'"[\s\S]*?href="#'.preg_quote($anchor, '/').'"/', $html, "the {$code} card links to #{$anchor} ({$locale})");
                $this->assertMatchesRegularExpression('/class="toc__link" href="#'.preg_quote($anchor, '/').'"/', $html, "the contents list #{$anchor} ({$locale})");
            }
            $this->assertStringContainsString('href="#knowledge-top"', $html, "back to the guide directory ({$locale})");
        }
    }

    public function test_search_and_topic_controls_use_the_approved_labels_and_render_every_count(): void
    {
        foreach (self::LOCALES as $locale) {
            app()->setLocale($locale);
            $html = $this->html($locale);
            foreach (['resources.search.label', 'resources.search.placeholder', 'resources.topic.label', 'resources.topic.all', 'resources.clear'] as $key) {
                $this->assertStringContainsString(e(ui($key, $locale)), $html, "{$key} ({$locale})");
            }
            foreach (content()->guideCategories($locale) as $category) {
                $this->assertStringContainsString('data-kc-topic-chip="'.$category['code'].'"', $html, "topic chip {$category['code']} ({$locale})");
            }
            $this->assertMatchesRegularExpression('#<script type="application/json" data-kc-strings>(.+?)</script>#s', $html);
            preg_match('#<script type="application/json" data-kc-strings>(.+?)</script>#s', $html, $m);
            $strings = json_decode($m[1], true);
            $this->assertSame(ui('resources.no_results', $locale), $strings['none']);
            $this->assertCount(count($this->guides()) + 1, $strings['results'], "a message for 0 … 8 results, one per possible count ({$locale})");
            foreach ($strings['results'] as $n => $message) {
                $this->assertSame(trans_choice('proposed.d2.resources_page.results', (int) $n, ['count' => '__N__'], $locale), $message);
                // The number is a placeholder the script isolates in a <bdi>; Arabic singular and dual forms
                // carry no numeral at all.
                $this->assertDoesNotMatchRegularExpression('/\d/', $message, "no raw number in the message ({$locale}, {$n})");
                if ($locale !== 'ar' && (int) $n > 0) {
                    $this->assertStringContainsString('__N__', $message, "the count is a placeholder ({$locale}, {$n})");
                }
            }
        }
    }

    public function test_related_service_consultation_and_sources_links(): void
    {
        foreach (self::LOCALES as $locale) {
            app()->setLocale($locale);
            foreach ($this->guides() as $code => $anchor) {
                $guide = content()->guide($code, $locale);
                $article = $this->article($locale, $code);
                $service = null;
                foreach ($guide['body']['related']['items'] as $item) {
                    if (preg_match('/^S\d{2}$/', $item['target'])) {
                        $service = $item['target'];
                        $this->assertStringContainsString('href="'.SiteUrl::service($service, $locale).'"', $article, "{$code} links to its service ({$locale})");
                        $this->assertStringContainsString('aria-label="'.e($item['label']).'"', $article, "the service card is named by the approved label ({$locale})");
                    }
                }
                if ($code === 'G05') {
                    // The client's last fix (2026-11-30): no "Read also" link to the removed legal translation guide.
                    $this->assertStringNotContainsString('#legal-translation', $article);
                    $service = 'S10';
                }
                $this->assertNotNull($service);
                $this->assertStringContainsString('href="'.e(Prefill::url(['service' => $service], $locale)).'"', $article, "{$code}: the consultation CTA pre-fills {$service} ({$locale})");
                $this->assertSame(setting('whatsapp_url', $locale), Prefill::url(['service' => $service], $locale)); // WhatsApp only (client PDF item 7)
                foreach ($guide['body']['sources']['items'] as $source) {
                    $this->assertMatchesRegularExpression('#<a [^>]*href="'.preg_quote(e($source['url']), '#').'"[^>]*target="_blank" rel="noopener noreferrer"#', $article, "{$code}: official source opens in a new tab ({$locale})");
                }
            }
        }
    }

    /**
     * The client's final changes, item 10: every external link of the page (the official sources, WhatsApp) opens
     * in a new tab with target="_blank" rel="noopener noreferrer" and says so to assistive technology (the visually
     * hidden "(opens in a new tab)", or the control's aria-label); no official link is left out, in every language.
     */
    public function test_every_external_link_opens_in_a_new_tab_and_says_so(): void
    {
        foreach (self::LOCALES as $locale) {
            app()->setLocale($locale);
            $main = $this->main($locale);
            preg_match_all('#<a\b([^>]*)\bhref="(https?://[^"]+)"([^>]*)>(.*?)</a>#s', $main, $links, PREG_SET_ORDER);
            $external = array_values(array_filter($links, fn ($l) => ! str_starts_with($l[2], url('/'))));
            $sources = array_merge(...array_map(fn ($g) => array_column($g['body']['sources']['items'] ?? [], 'url'), content()->guides($locale)));
            $this->assertNotSame([], $sources, $locale);
            $hrefs = array_map(fn ($l) => html_entity_decode($l[2]), $external);
            foreach ($sources as $url) {
                $this->assertContains($url, $hrefs, "{$locale}: {$url} is linked");
            }
            foreach ($external as $link) {
                $attrs = $link[1].' '.$link[3];
                $this->assertMatchesRegularExpression('/\btarget="_blank"/', $attrs, "{$locale}: {$link[2]}");
                $this->assertMatchesRegularExpression('/\brel="noopener noreferrer"/', $attrs, "{$locale}: {$link[2]}");
                $hint = str_contains($link[4], 'class="sr-only"') || preg_match('/\baria-label="[^"]*'.preg_quote(e(proposed('external.new_tab')), '/').'/u', $attrs) === 1;
                $this->assertTrue($hint, "{$locale}: {$link[2]} announces the new tab");
            }
        }
    }

    /** The client's final changes, items 11 and 12: the client's exact note texts (docs/briefs/client-final-changes-2026-11-25.md). */
    private const EXTERNAL_NOTES = [
        'ar' => 'ملاحظة حول الروابط الخارجية: تتضمن هذه الصفحة روابط إلى مصادر رسمية وجهات حكومية أو تنظيمية في دولة الإمارات. تم اختيار الروابط العربية الرسمية حيثما كانت متاحة. وفي بعض الحالات، قد تفتح بعض المصادر الرسمية باللغة الإنجليزية إذا لم تكن النسخة العربية متاحة أو إذا كانت الجهة تنشر الدليل المعني باللغة الإنجليزية فقط.',
        'ru' => 'Примечание о внешних ссылках: На этой странице размещены ссылки на официальные источники, государственные и регулирующие органы ОАЭ. Русскоязычные версии таких официальных материалов обычно недоступны, поэтому некоторые ссылки могут открываться на английском или арабском языке. Мы используем только официальные источники, когда они доступны, и не заменяем их неофициальными блогами или сторонними материалами.',
    ];

    /**
     * Items 11 and 12: the note on external links, the client's text unchanged, once, before the guides that hold
     * the official sources (in the reading column, ahead of the first guide), as a role="note" box; none on the
     * English page (the PDF gives none). Its style: white, a 1 px gold edge, no icon, no warning or error tone.
     */
    public function test_the_external_links_note_shows_the_clients_text_on_the_arabic_and_russian_pages_only(): void
    {
        foreach (self::LOCALES as $locale) {
            app()->setLocale($locale);
            $main = $this->main($locale);
            $expected = self::EXTERNAL_NOTES[$locale] ?? null;
            if ($expected === null) {
                $this->assertStringNotContainsString('data-kc-extnote', $main, "{$locale}: no note");

                continue;
            }
            $this->assertSame(1, preg_match_all('#<div class="kc-extnote" role="note" data-kc-extnote>(.*?)</div>#s', $main, $notes), $locale);
            $this->assertSame($expected, $this->text($notes[1][0]), "{$locale}: the client's text, unchanged");
            $this->assertStringNotContainsString('data-icon', $notes[1][0], 'no icon');
            [$lead] = explode(':', $expected, 2);
            $this->assertStringContainsString('<strong class="kc-extnote__lead">'.e($lead).':</strong>', $notes[1][0]);
            // Before the first guide, inside the reading column that holds the official sources.
            $at = strpos($main, 'data-kc-extnote');
            $this->assertGreaterThan(strpos($main, 'id="kc-guides"'), $at);
            $this->assertLessThan(strpos($main, 'data-kc-guide="'), $at);
        }

        $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(resource_path('css/d2/pages/resources.css')));
        $this->assertMatchesRegularExpression('/\.kc-extnote \{[^}]*background: var\(--canvas\);\s*border: var\(--line-w\) solid var\(--gold\);\s*border-radius: var\(--radius-card\);/', $css);
        $this->assertDoesNotMatchRegularExpression('/\.kc-extnote[^{]*\{[^}]*(--warning|--danger|--badge-warning|--badge-danger)/', $css);
    }

    /** Items 11 and 12: once the CMS holds the note (ui "resources.external_note"), it wins; an empty English text shows nothing. */
    public function test_the_external_links_note_follows_the_cms_once_it_holds_one(): void
    {
        // The client-approved layer created the string (database/content/client); the admin edits it.
        UiString::query()->updateOrCreate(['group' => 'ui', 'key' => 'resources.external_note'], [
            'text' => ['en' => '', 'ar' => 'ملاحظة حول الروابط الخارجية: نص من لوحة التحكم.', 'ru' => self::EXTERNAL_NOTES['ru']],
            'copy_source' => CopySource::CLIENT_APPROVED,
            'status' => Status::PUBLISHED,
            'note' => 'test',
        ]);
        ContentCache::bump();

        $this->assertStringNotContainsString('data-kc-extnote', $this->main('en'));
        $this->assertStringNotContainsString('⟦', $this->main('en'));
        app()->setLocale('ar');
        $this->assertStringContainsString('<strong class="kc-extnote__lead">ملاحظة حول الروابط الخارجية:</strong> نص من لوحة التحكم.', $this->main('ar'));
    }

    /**
     * The client's final changes, item 7 (WhatsApp only, the form removed): when the guide search finds nothing, its
     * status row offers "Contact Us on WhatsApp" (the approved WA01 link, a new tab, the WhatsApp mark) beside the
     * approved message; d2Resources shows it only for a result count of 0.
     */
    public function test_a_search_without_result_offers_whatsapp(): void
    {
        foreach (self::LOCALES as $locale) {
            app()->setLocale($locale);
            $html = $this->html($locale);
            $this->assertSame(1, preg_match('#<div class="kc-find__foot" data-kc-foot hidden>(.*?)</div>\s*<script#s', $html, $foot), $locale);
            $this->assertSame(1, preg_match('#<a\b[^>]*class="[^"]*kc-find__whatsapp[^"]*"[^>]*>.*?</a>#s', $foot[1], $wa), $locale);
            $this->assertStringContainsString('href="'.e(setting('whatsapp_url')).'"', $wa[0]);
            $this->assertMatchesRegularExpression('/\btarget="_blank"/', $wa[0]);
            $this->assertMatchesRegularExpression('/\brel="noopener noreferrer"/', $wa[0]);
            $this->assertMatchesRegularExpression('/\bdata-kc-whatsapp\b[^>]*\bhidden\b|\bhidden\b[^>]*\bdata-kc-whatsapp\b/', $wa[0], 'hidden until nothing matches');
            $this->assertStringContainsString('data-brand="whatsapp"', $wa[0]);
            $this->assertStringContainsString(e(ui('cta.whatsapp')), $wa[0]);
            $this->assertStringNotContainsString('consultation-form', $foot[1]);
        }
        $js = (string) file_get_contents(resource_path('js/d2/components/resources.js'));
        $this->assertStringContainsString("whatsapp: finder?.querySelector('[data-kc-whatsapp]') ?? null,", $js);
        $this->assertStringContainsString('if (ui.whatsapp) ui.whatsapp.hidden = count !== 0;', $js);
    }

    public function test_contact_section_follows_the_contact_rules(): void
    {
        foreach (self::LOCALES as $locale) {
            $html = $this->html($locale);
            $this->assertStringContainsString('href="'.e(SiteUrl::consultation($locale)).'"', $html, "consultation goes to the home form until P07 is released ({$locale})");
            $this->assertStringContainsString('href="'.e(setting('whatsapp_url', $locale)).'"', $html, "approved WhatsApp draft ({$locale})");
            // the kit's contact channels (Design 2.1: one channel pattern with every CTA panel and the footer)
            $this->assertMatchesRegularExpression('#<a class="channel channel--phone" href="tel:\+971524666191">[\s\S]*?<bdi class="channel__text" dir="ltr">\+971524666191</bdi>#', $html, "telephone isolated left to right ({$locale})");
            $this->assertMatchesRegularExpression('#<a class="channel channel--email" href="mailto:info@summitlegaluae.com">[\s\S]*?<bdi class="channel__text" dir="ltr">info@summitlegaluae.com</bdi>#', $html, "e-mail isolated left to right ({$locale})");
            // the request and WhatsApp buttons share one height on phones (resources.css .kc-contact__buttons)
            $this->assertMatchesRegularExpression('#<div class="kc-contact__buttons">\s*<a class="btn [^"]*btn--ink#', $html);
            $main = mb_strtolower($this->text($this->main($locale)));
            foreach (['law firm', 'free consultation', '24/7', 'years of experience', 'success rate'] as $banned) {
                $this->assertStringNotContainsString($banned, $main, "no '{$banned}' ({$locale})");
            }
        }
    }

    public function test_proposed_copy_exists_in_every_language_and_is_marked(): void
    {
        $keys = array_keys(require lang_path('en/proposed-d2/resources_page.php'));
        $this->assertNotEmpty($keys);
        foreach (['ar', 'ru'] as $locale) {
            $translated = require lang_path("{$locale}/proposed-d2/resources_page.php");
            $this->assertSame($keys, array_keys($translated), "same keys in {$locale}");
            foreach ($translated as $key => $value) {
                $this->assertNotSame((require lang_path('en/proposed-d2/resources_page.php'))[$key], $value, "{$key} is translated in {$locale}");
            }
        }
        // The plurals (trans_choice): Arabic zero, one, two, few, many, other; Russian one, few, many. The
        // disclosure labels are plain strings.
        foreach (['category_count', 'results'] as $key) {
            $this->assertCount(2, explode('|', (require lang_path('en/proposed-d2/resources_page.php'))[$key]), "{$key}: two English forms");
            $this->assertCount(6, explode('|', (require lang_path('ar/proposed-d2/resources_page.php'))[$key]), "{$key}: six Arabic forms");
            $this->assertCount(3, explode('|', (require lang_path('ru/proposed-d2/resources_page.php'))[$key]), "{$key}: three Russian forms");
        }
        foreach (['guide_open', 'guide_close'] as $key) {
            foreach (self::LOCALES as $locale) {
                $this->assertStringNotContainsString('|', (require lang_path("{$locale}/proposed-d2/resources_page.php"))[$key], "{$key} is one string ({$locale})");
            }
        }
        $html = $this->html('en');
        $this->assertMatchesRegularExpression('/class="kc-dir__count" data-copy-status="proposed"/', $html, 'the category count is marked proposed');
        // Design 2.1 (brief §3.6 rules 5, 9 and 10): the guides carry no generated cover banner, no repeated
        // "N min read" line with its clock and no object glyphs or arrows on their related links.
        $this->assertStringNotContainsString('kc-guide__meta', $html, 'no reading time on the guides');
        $this->assertStringNotContainsString('kc-guide__cover', $html, 'no cover banner on the guides');
        $guides = substr($html, (int) strpos($html, 'id="kc-guides"'));
        $this->assertStringNotContainsString('data-icon="clock"', $guides);
        $this->assertStringNotContainsString('data-icon="arrow"', $guides);
        $this->assertStringNotContainsString('kc-link__icon', $guides);
        $this->assertSame(count($this->guides()), substr_count($html, '<span class="kc-guide__toggle-open" data-copy-status="proposed">'), 'the disclosure labels are marked proposed');
        $this->assertSame(count($this->guides()), substr_count($html, '<span class="kc-guide__toggle-close" data-copy-status="proposed">'));
    }

    public function test_every_guide_has_its_compact_phone_card_and_a_disclosure(): void
    {
        foreach (self::LOCALES as $locale) {
            app()->setLocale($locale);
            $html = $this->html($locale);
            foreach ($this->guides() as $code => $anchor) {
                $guide = content()->guide($code, $locale);
                $article = $this->article($locale, $code);
                $card = strpos($article, '<div class="kc-guide__card">');
                $title = strpos($article, 'id="'.$anchor.'"');
                $body = strpos($article, '<div class="kc-guide__body" id="'.$anchor.'-body" data-kc-body>');
                $this->assertNotFalse($card, "{$code} card part ({$locale})");
                $this->assertNotFalse($body, "{$code} body part ({$locale})");
                $this->assertTrue($card < $title && $title < $body, "{$code}: the H2 is in the card, before the body ({$locale})");

                // The approved card summary shows once on the page: on the directory card, never again in the guide's
                // phone card (QA round 1: the phone page printed every summary twice).
                $this->assertStringNotContainsString('kc-guide__summary', $article, "{$code}: no second summary ({$locale})");
                $summary = $this->squash((string) ($guide['card_summary'] ?: $guide['home_summary']));
                $this->assertSame(1, substr_count($this->text($html), $summary), "{$code}: the approved summary once, on its directory card ({$locale})");

                // The disclosure: a button (folded state in the HTML: the CSS opens nothing without JavaScript),
                // controlling the body and described by the guide's title; both labels proposed.
                $this->assertSame(1, preg_match('#<button class="[^"]*\bkc-guide__toggle\b[^"]*"[^>]*>#', $article, $toggle), "{$code} disclosure ({$locale})");
                foreach (['type="button"', 'aria-expanded="false"', 'aria-controls="'.$anchor.'-body"', 'aria-describedby="'.$anchor.'"', 'data-kc-toggle'] as $attribute) {
                    $this->assertStringContainsString($attribute, $toggle[0], "{$code} disclosure {$attribute} ({$locale})");
                }
                $this->assertStringContainsString('>'.e(d2p('resources_page.guide_open', [], $locale)).'</span>', $article);
                $this->assertStringContainsString('>'.e(d2p('resources_page.guide_close', [], $locale)).'</span>', $article);

                // Every section of the guide is inside its body.
                foreach (['-audience', '-steps', '-related'] as $part) {
                    $at = strpos($article, 'id="'.$anchor.$part.'"');
                    if ($at !== false) {
                        $this->assertGreaterThan($body, $at, "{$anchor}{$part} is in the body ({$locale})");
                    }
                }
            }

            // The arrival script (an address naming a guide or an anchor inside one opens that guide before the
            // first paint): after the nine guides, nonce'd for the CSP.
            $last = strrpos($html, 'data-kc-guide="');
            $script = strpos($html, "closest('[data-kc-guide]')", $last);
            $this->assertNotFalse($script, "the arrival script follows the guides ({$locale})");
            $this->assertMatchesRegularExpression('#<script nonce="[^"]+">\s*\(function \(\) \{#', substr($html, $script - 400, 400), "the arrival script carries the nonce ({$locale})");
        }
    }

    public function test_the_search_line_shows_in_full_and_the_topic_chips_never_wrap(): void
    {
        foreach (self::LOCALES as $locale) {
            app()->setLocale($locale);
            $html = $this->html($locale);
            // D09, the FAQ search's solution: the approved placeholder stays the input's placeholder (the accessible
            // one) and a wrapping copy (aria-hidden) shows it in full inside the box while the field is empty, so a
            // phone shows the whole line on two lines; it is never cut and never moved out of the field.
            $line = e(ui('resources.search.placeholder', $locale));
            $this->assertMatchesRegularExpression('#<div class="kc-find__box" data-kc-box>\s*<span class="control[^"]*"\s*>[\s\S]*?\bid="kc-q"[\s\S]*?<span class="kc-find__hint" aria-hidden="true">'.preg_quote($line, '#').'</span>\s*</div>#', $html, $locale);
            $this->assertSame(1, preg_match('#<input [^>]*\bid="kc-q"[^>]*>#', $html, $input), $locale);
            $this->assertStringContainsString('placeholder="'.$line.'"', $input[0], $locale);
            $this->assertStringNotContainsString('kc-q-hint', $html, 'no help text under the label: the line stays in the field');
        }
        $css = file_get_contents(resource_path('css/d2/pages/resources.css'));
        $this->assertMatchesRegularExpression('/\.kc-find__box:has\(\.input:placeholder-shown\) \.kc-find__hint \{\s*display: block;/', $css);
        $this->assertMatchesRegularExpression('/\.kc-find__hint \{[^}]*text-wrap: balance;/', $css);
        $this->assertMatchesRegularExpression('/\.kc-find__form \{\s*grid-template-columns: minmax\(0, 7fr\) minmax\(0, 5fr\);/', $css, 'one line from 1280 px in Russian');
        $js = file_get_contents(resource_path('js/d2/components/resources.js'));
        $this->assertStringContainsString("finder.querySelector('[data-kc-box]')", $js, 'a press in the box focuses the field');
        // Chips: one line each (brief §3.5, 32 px pills), wrapping as a row from 768 px.
        $this->assertMatchesRegularExpression('/\.kc-find__chips \{[^}]*& \.chip \{\s*flex: none;\s*white-space: nowrap;/s', $css);
        $this->assertStringNotContainsString('white-space: normal', $css);
    }

    public function test_phones_choose_the_topic_in_a_picker_that_shows_every_name_whole(): void
    {
        // D30 / D41 rule (no half-cut label): no phone row holds every approved category name on one line (RU
        // «Цифровые доказательства и организация бизнеса» is wider than a 390 px phone's panel), so a sideways chip
        // row always cut one under its fade. Below 768 px the topic is a native picker labelled "Topic"; its box
        // shows the chosen approved name whole (an aria-hidden copy that wraps), the transparent <select> over it.
        foreach (self::LOCALES as $locale) {
            app()->setLocale($locale);
            $html = $this->html($locale);
            $this->assertMatchesRegularExpression('#<div class="kc-find__chips" role="group" aria-labelledby="kc-topic-label">#', $html, $locale);
            $this->assertSame(1, preg_match('#<select class="kc-find__select" id="kc-topic" aria-labelledby="kc-topic-label" data-kc-topic-select>(.*?)</select>#s', $html, $select), $locale);
            preg_match_all('#<option value="([^"]*)"[^>]*>([^<]*)</option>#', $select[1], $options, PREG_SET_ORDER);
            $categories = content()->guideCategories($locale);
            $this->assertCount(count($categories) + 1, $options, "all topics + one option per category ({$locale})");
            $this->assertSame(['', e(ui('resources.topic.all', $locale))], [$options[0][1], trim($options[0][2])], $locale);
            foreach (array_values($categories) as $i => $category) {
                $this->assertSame((string) $category['code'], $options[$i + 1][1], $locale);
                $this->assertSame(e((string) $category['name']), trim($options[$i + 1][2]), "the approved name, whole ({$locale})");
            }
            $this->assertStringContainsString('<span class="kc-find__pick-value" aria-hidden="true" data-kc-topic-value>'.e(ui('resources.topic.all', $locale)).'</span>', $html, $locale);
        }
        $css = file_get_contents(resource_path('css/d2/pages/resources.css'));
        $this->assertMatchesRegularExpression('/@media \(width < 768px\) \{\s*\.kc-find__chips \{\s*display: none;\s*\}\s*\.kc-find__pick \{[^}]*display: grid;/s', $css, 'one control per width');
        $this->assertMatchesRegularExpression('/\.kc-find__pick-value \{[^}]*line-height: calc\(var\(--field-h\) - 2 \* var\(--line-w\) - 2 \* var\(--pick-pad\)\);[^}]*text-wrap: balance;/s', $css, 'one line fills 48 px, a long name wraps');
        $this->assertMatchesRegularExpression('/\.kc-find__select \{[^}]*position: absolute;\s*inset: 0;[^}]*opacity: 0;/s', $css, 'the native control covers the box');
        $this->assertStringNotContainsString('mask-fade', $css, 'no sideways row with a fade any more');
        $js = file_get_contents(resource_path('js/d2/components/resources.js'));
        $this->assertStringContainsString("ui.select?.addEventListener('change', onPick)", $js);
        $this->assertStringContainsString('topicLabel(ui.select.options, ui.topic)', $js, 'the box follows the chosen topic');
    }

    public function test_mistakes_to_avoid_take_the_service_pages_treatment(): void
    {
        // Finding (D07, §3.6 rule 5): one treatment for the same list: the cool band panel with a cross per item, as
        // on S01–S11; never the warm warning callout with plain bullets.
        foreach (self::LOCALES as $locale) {
            app()->setLocale($locale);
            foreach ($this->guides() as $code => $anchor) {
                $article = $this->article($locale, $code);
                $items = content()->guide($code, $locale)['body']['mistakes']['items'] ?? [];
                $this->assertMatchesRegularExpression('#<section class="prose__section prose__section--panel" id="'.$anchor.'-mistakes">\s*<h3 class="prose__heading">#', $article, "{$code} ({$locale})");
                preg_match('#id="'.$anchor.'-mistakes">(.*?)</section>#s', $article, $panel);
                $this->assertSame(count($items), substr_count($panel[1] ?? '', 'data-icon="close"'), "{$code}: a cross per mistake ({$locale})");
                $this->assertStringNotContainsString('callout--warning', $article, "{$code} ({$locale})");
            }
        }
    }

    public function test_guide_titles_land_with_the_whole_card_clear_of_the_bars_and_the_closing_blocks_share_one_width(): void
    {
        $css = file_get_contents(resource_path('css/d2/pages/resources.css'));
        // the title's scroll margin includes the contents bar and the guide's top above the title (--kc-lead)
        $this->assertMatchesRegularExpression('/\.kc-guide \.kc-guide__title \{\s*scroll-margin-block-start: calc\(var\(--toc-bar-h\) \+ var\(--s-4\) \+ var\(--kc-lead\)\);/', $css);
        $this->assertMatchesRegularExpression('/\.js \.kc-guide \{\s*--kc-lead: calc\(var\(--line-w\) \+ var\(--pad-card\) \+ var\(--lh-ui\) \+ var\(--s-2\)\);/', $css);
        $js = file_get_contents(resource_path('js/d2/components/resources.js'));
        $this->assertStringContainsString("article.style.setProperty('--kc-lead'", $js, 'measured per guide through CSSOM');
        // "Scope of Information and Services" is the kit's one scope note (P02, P03, P04, S01–S11), container-wide
        // under the consultation panel: from 1024 px the heading on the page grid's first columns and the text from
        // the next column line, as P02's approved sections (pages/inner.css .inner-scope--wide).
        $this->assertStringContainsString('class="prose prose--md kc-scope__prose inner-scope inner-scope--wide"', $this->html('en'));
        $this->assertStringNotContainsString('.kc-scope__prose', $css, 'no page-specific scope layout');
    }
}
