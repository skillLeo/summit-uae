<?php

namespace Tests\Feature\Seo;

use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** HSTS on https responses, held back with SUMMIT_HSTS=false until SSL is confirmed on launch day (launch notes). */
final class HstsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContentSeeder::class);
        $this->withoutVite();
    }

    public function test_https_responses_carry_hsts_by_default(): void
    {
        $this->get('https://www.summitlegaluae.com/en/')->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_the_switch_holds_it_back(): void
    {
        config(['summit.hsts' => false]);
        $this->get('https://www.summitlegaluae.com/en/')->assertOk()->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_plain_http_never_carries_it(): void
    {
        $this->get('http://www.summitlegaluae.com/en/')->assertHeaderMissing('Strict-Transport-Security');
    }
}
