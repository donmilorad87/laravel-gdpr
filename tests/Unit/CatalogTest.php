<?php

namespace BlazingSun\Gdpr\Tests\Unit;

use BlazingSun\Gdpr\Consent\Catalog;
use BlazingSun\Gdpr\Settings;
use BlazingSun\Gdpr\Tests\TestCase;

class CatalogTest extends TestCase
{
    private function addServices(): void
    {
        app(Settings::class)->saveBanner(['services' => [
            ['key' => 'ga', 'name' => 'Google Analytics', 'category' => 'statistics', 'provider' => 'Google', 'purpose' => 'Stats', 'duration' => '2 years', 'cookies' => '_ga,_ga_*', 'block' => 'googletagmanager.com,google-analytics.com'],
            ['key' => 'matomo', 'name' => 'Matomo', 'category' => 'statistics', 'provider' => 'Self', 'purpose' => 'Stats', 'duration' => '1 year', 'cookies' => '_pk_*', 'block' => 'matomo.example'],
            ['key' => 'youtube', 'name' => 'YouTube', 'category' => 'third_party', 'provider' => 'Google', 'purpose' => 'Video', 'duration' => '', 'cookies' => '', 'block' => 'youtube.com'],
        ]]);
    }

    public function test_defaults_have_five_categories_and_built_in_services(): void
    {
        $catalog = app(Catalog::class);
        $this->assertSame(['necessary', 'preferences', 'statistics', 'marketing', 'third_party'], array_keys($catalog->categories()));
        $this->assertSame(['consent', 'session', 'theme', 'language'], array_keys($catalog->services()));
        $this->assertStringContainsString(config('session.cookie'), $catalog->services()['session']['cookies']);
        $this->assertSame(['consent', 'session'], $catalog->necessaryServices());
    }

    public function test_category_is_allowed_only_when_all_its_services_are(): void
    {
        $this->addServices();
        $catalog = app(Catalog::class);

        $this->assertSame(['necessary'], $catalog->categoriesFor(['consent', 'session', 'ga']));
        $this->assertSame(['necessary', 'statistics'], $catalog->categoriesFor(['consent', 'session', 'ga', 'matomo']));
        // Empty categories (marketing) are never "fully allowed".
        $this->assertNotContains('marketing', $catalog->categoriesFor(array_keys($catalog->services())));
    }

    public function test_has_distinguishes_category_and_service_keys(): void
    {
        $this->addServices();
        $catalog = app(Catalog::class);
        $allowed = ['consent', 'session', 'ga'];

        $this->assertTrue($catalog->allows($allowed, 'ga'));
        $this->assertFalse($catalog->allows($allowed, 'statistics'));
        $this->assertTrue($catalog->allows($allowed, 'necessary'));
        $this->assertFalse($catalog->allows($allowed, 'youtube'));
    }

    public function test_changing_services_bumps_consent_version(): void
    {
        $settings = app(Settings::class);
        $before = $settings->banner()['consent_version'];
        $this->addServices();
        $this->assertSame($before + 1, $settings->banner()['consent_version']);
        $settings->saveBanner(['text' => 'New text']);
        $this->assertSame($before + 1, $settings->banner()['consent_version']);
    }

    public function test_banner_hash_is_sha256_and_changes_with_text(): void
    {
        $catalog = app(Catalog::class);
        $hash = $catalog->bannerHash();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $hash);
        app(Settings::class)->saveBanner(['text' => 'Different text']);
        $this->assertNotSame($hash, app(Catalog::class)->bannerHash());
    }
}
