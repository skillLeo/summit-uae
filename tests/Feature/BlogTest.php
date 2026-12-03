<?php

namespace Tests\Feature;

use App\Content\Cms\Editing\Preview;
use App\Content\Cms\Editing\Publisher;
use App\Models\Content\BlogCategory;
use App\Models\Content\BlogPost;
use App\Models\User;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The blog (client, 2026-12-03; App\Support\Blog, App\Http\Controllers\BlogController): hidden until a post is
 * published; list, categories, pages, post, RSS; canonical, hreflang only for the post's languages, BlogPosting and
 * BreadcrumbList, Open Graph article, the sitemap; the Blog link in the menu; the admin screens.
 */
final class BlogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
        $this->withoutVite();
    }

    private function makePost(string $code, string $slug, array $title, array $extra = []): BlogPost
    {
        $post = new BlogPost;
        $post->setRawAttributes(['code' => $code, 'status' => 'draft', 'copy_source' => 'pending']);
        $body = array_map(fn ($t) => $t === null ? null : '<p>'.str_repeat('Text of the article. ', 50).'</p><script>alert(1)</script>', $title);
        Publisher::saveDraft($post, $extra + ['slug' => $slug, 'category' => 'bc-01', 'title' => $title, 'excerpt' => array_map(fn ($t) => $t === null ? null : 'Summary.', $title), 'body' => $body]);
        Publisher::publish($post);

        return $post;
    }

    public function test_the_blog_is_hidden_while_no_post_is_published(): void
    {
        $this->assertSame('draft', BlogPost::query()->findOrFail('BP001')->status, 'the sample post is a draft');
        foreach (['/en/blog/', '/ar/blog/', '/en/blog/sample-post-how-the-blog-works/', '/en/blog/feed.xml', '/en/blog/page/2/'] as $path) {
            $this->get($path)->assertNotFound();
        }
        $this->get('/en/')->assertOk()->assertDontSee('/en/blog/', false);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/blog/', false);
    }

    public function test_a_published_post_opens_the_blog_with_its_seo(): void
    {
        Publisher::publish(BlogCategory::query()->findOrFail('bc-01'));
        $this->makePost('BP101', 'first-post', ['en' => 'First post', 'ar' => 'المقال الأول', 'ru' => null], ['featured' => true, 'tags' => ['en' => ['one', 'two']]]);

        $this->get('/en/blog/')->assertOk()->assertSee('First post')->assertSee('rel="canonical" href="https://www.summitlegaluae.com/en/blog/"', false);
        $this->get('/ru/blog/')->assertNotFound(); // no post in Russian: no Russian blog
        $html = (string) $this->get('/en/blog/first-post/')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert', $html, 'the article is cleaned');
        $this->assertStringContainsString('<link rel="canonical" href="https://www.summitlegaluae.com/en/blog/first-post/">', $html);
        $this->assertStringContainsString('hreflang="ar" href="https://www.summitlegaluae.com/ar/blog/first-post/"', $html);
        $this->assertStringNotContainsString('<link rel="alternate" hreflang="ru"', $html, 'hreflang only for the languages the post exists in');
        $this->assertStringContainsString('<meta property="og:type" content="article">', $html);
        $this->assertStringContainsString('"@type":"BlogPosting"', $html);
        $this->assertStringContainsString('"@type":"BreadcrumbList"', $html);
        $this->assertStringContainsString('"author":{"@id":"https://www.summitlegaluae.com/#organization"}', $html);
        $this->assertStringContainsString('application/rss+xml', $html);
        $this->get('/ru/blog/first-post/')->assertNotFound();

        // The menu link sits right after Legal Resources.
        $home = (string) $this->get('/en/')->getContent();
        $this->assertMatchesRegularExpression('#/en/resources/"[^>]*>[^<]+</a>\s*</li>\s*<li class="d2-nav__item" data-nav-key="blog">#', $home);

        $sitemap = (string) $this->get('/sitemap.xml')->getContent();
        $this->assertStringContainsString('<loc>https://www.summitlegaluae.com/en/blog/first-post/</loc>', $sitemap);
        $this->assertStringContainsString('<loc>https://www.summitlegaluae.com/ar/blog/first-post/</loc>', $sitemap);
        $this->assertStringNotContainsString('/ru/blog/', $sitemap);

        $feed = $this->get('/en/blog/feed.xml')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8');
        $xml = simplexml_load_string((string) $feed->getContent());
        $this->assertSame('First post', (string) $xml->channel->item[0]->title);
        $this->assertSame('https://www.summitlegaluae.com/en/blog/first-post/', (string) $xml->channel->item[0]->link);
        $this->assertNotNull(BlogPost::query()->findOrFail('BP101')->date, 'the date is set on the first publish');
    }

    public function test_pages_and_categories_are_their_own_addresses(): void
    {
        Publisher::publish(BlogCategory::query()->findOrFail('bc-01'));
        for ($i = 1; $i <= 11; $i++) {
            $this->makePost(sprintf('BP2%02d', $i), "post-{$i}", ['en' => "Post {$i}", 'ar' => null, 'ru' => null]);
        }
        $this->get('/en/blog/page/2/')->assertOk()->assertSee('rel="canonical" href="https://www.summitlegaluae.com/en/blog/page/2/"', false);
        $this->get('/en/blog/page/1/')->assertStatus(301)->assertHeader('Location', '/en/blog/');
        $this->get('/en/blog/page/3/')->assertNotFound();
        $this->get('/en/blog/category/sample-category/')->assertOk();
        $this->get('/en/blog/category/nope/')->assertNotFound();
    }

    public function test_a_signed_preview_shows_a_draft_post(): void
    {
        $this->get('/en/blog/sample-post-how-the-blog-works/')->assertNotFound();
        // Last: a signed preview leaves the test's shared content repository in preview mode.
        $draft = BlogPost::query()->findOrFail('BP001');
        $url = Preview::url($draft, 'en');
        $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);
        $this->get($path)->assertOk()->assertSee('Sample post: how the blog works');
    }

    public function test_the_admin_screens(): void
    {
        $admin = $this->grantRole(User::factory()->create(), 'super_admin');
        $this->actingAs($admin);
        $this->get('/admin/blog-posts')->assertOk()->assertSee('Sample post: how the blog works');
        $this->get('/admin/blog-posts/BP001/edit')->assertOk();
        $this->get('/admin/blog-posts/create')->assertOk();
        $this->get('/admin/blog-categories')->assertOk();
        $editor = $this->grantRole(User::factory()->create(), 'editor');
        $this->actingAs($editor);
        $this->get('/admin/blog-posts')->assertOk();
    }
}
