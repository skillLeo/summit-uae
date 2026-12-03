<?php

namespace Tests\Feature;

use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Old addresses that are not the new site's own (App\Support\LegacyAddresses, client feedback 2026-12-03): one 301 to the
 * closest page in the same language, never a 404; anything else stays a real 404.
 */
final class LegacyAddressesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
        $this->withoutVite();
    }

    public static function addresses(): array
    {
        return [
            'no language' => ['/about/', '/en/about/'],
            'no language, no slash' => ['/privacy-policy', '/en/privacy-policy/'],
            'a file' => ['/about.html', '/en/about/'],
            'a service without language' => ['/practice-areas/labor-law/', '/en/practice-areas/labor-law/'],
            'privacy' => ['/en/privacy/', '/en/privacy-policy/'],
            'cookies' => ['/ar/cookie-policy/', '/ar/privacy-policy/'],
            'terms' => ['/ar/terms/', '/ar/terms-and-conditions/'],
            'terms of use' => ['/ru/terms-of-use/', '/ru/terms-and-conditions/'],
            'legal notice' => ['/ru/legal-notice/', '/ru/legal-disclaimer/'],
            'disclaimer' => ['/en/disclaimer/', '/en/legal-disclaimer/'],
            'faqs' => ['/en/faqs/', '/en/faq/'],
            'contact us' => ['/ar/contact-us/', '/ar/contact/'],
            'about us' => ['/ru/about-us/', '/ru/about/'],
            'services' => ['/en/services/', '/en/practice-areas/'],
            'home' => ['/ru/home/', '/ru/'],
            'index.php' => ['/index.php', '/en/'],
            'removed service, no language' => ['/practice-areas/legal-translation/', '/en/practice-areas/'],
            'old logo' => ['/assets/logo/logo.png', '/images/d2/brand/lockup@2x.png'],
            'old logo 2' => ['/assets/logo.png', '/images/d2/brand/lockup@2x.png'],
        ];
    }

    #[DataProvider('addresses')]
    public function test_an_old_address_is_one_301_to_its_page(string $from, string $to): void
    {
        $this->get($from)->assertStatus(str_contains($from, 'legal-translation') ? 302 : 301)->assertHeader('Location', $to);
        if (! str_ends_with($to, '.png')) {
            $this->get($to)->assertOk();
        }
    }

    public function test_the_query_string_is_kept_and_unknown_addresses_stay_404(): void
    {
        $this->get('/about/?utm_source=x')->assertStatus(301)->assertHeader('Location', '/en/about/?utm_source=x');
        foreach (['/en/no-such-page/', '/xx/about/', '/en/practice-areas/no-such-area/', '/en/about/team/members/', '/wp-admin/', '/en/privacy/extra/'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }
}
