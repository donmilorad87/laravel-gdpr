<?php

namespace BlazingSun\Gdpr\Tests\Feature;

use BlazingSun\Gdpr\Consent\ConsentSigner;
use BlazingSun\Gdpr\Settings;
use BlazingSun\Gdpr\Tests\TestCase;

class BannerComponentTest extends TestCase
{
    public function test_banner_renders_buttons_dialog_switches_and_consent_mode_default(): void
    {
        $html = (string) $this->blade('<x-gdpr::banner />');
        foreach (['data-gdpr-banner', '<dialog', 'role="switch"', 'data-gdpr-action="accept_all"', 'data-gdpr-action="reject_all"', 'data-gdpr-consent-open', 'gdpr-fab', 'id="gdpr-catalog"'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringContainsString("gtag('consent', 'default'", $html);
        $this->assertStringContainsString('"ad_storage":"denied"', $html);
        $this->assertStringContainsString('"security_storage":"granted"', $html);
        // Only necessary is pre-ticked and disabled.
        $this->assertSame(substr_count($html, 'disabled'), substr_count($html, 'checked'));
    }

    public function test_blocking_keeps_the_original_view_on_the_response(): void
    {
        // Hosts (and their tests) rely on $response->original being the View, e.g. assertViewIs().
        $this->get('/page')->assertOk()->assertViewIs('gdpr-test::page');
    }

    public function test_optout_mode_uses_do_not_sell_wording(): void
    {
        app(Settings::class)->saveBanner(['mode' => 'optout']);
        $this->assertStringContainsString(e(__('Do not sell or share my personal information')), (string) $this->blade('<x-gdpr::banner />'));
    }

    public function test_consent_mode_default_reflects_a_valid_cookie(): void
    {
        app(Settings::class)->saveBanner(['services' => [['key' => 'ga', 'name' => 'GA', 'category' => 'statistics', 'cookies' => '_ga*', 'block' => '']]]);
        $version = app(Settings::class)->banner()['consent_version'];
        $cookie = app(ConsentSigner::class)->cookieValue('0b6f3b0e-7b51-4d8f-9a63-3c3b1f6b9c11', $version, ['consent', 'ga', 'session'], time());
        $this->withUnencryptedCookie('gdpr_consent', $cookie)->get('/page')
            ->assertSee('"analytics_storage":"granted"', false)
            ->assertSee('"ad_storage":"denied"', false);
    }

    public function test_cookie_declaration_lists_services_escaped(): void
    {
        app(Settings::class)->saveBanner(['services' => [['key' => 'ga', 'name' => '<b>GA</b>', 'category' => 'statistics', 'cookies' => '_ga,_ga_*', 'block' => '']]]);
        $html = (string) $this->blade('<x-gdpr::cookie-declaration />');
        $this->assertStringContainsString('&lt;b&gt;GA&lt;/b&gt;', $html);
        $this->assertStringContainsString('_ga, _ga_*', $html);
        $this->assertStringContainsString('data-gdpr-consent-open', $html);
    }

    public function test_admin_snippets_are_inert_templates(): void
    {
        app(Settings::class)->saveBanner(['services' => [['key' => 'ga', 'name' => 'GA', 'category' => 'statistics', 'script' => '<script>gtag()</script>']]]);
        $this->assertStringContainsString('<template data-gdpr-consent="ga"><script>gtag()</script></template>', (string) $this->blade('<x-gdpr::banner />'));
    }

    public function test_nothing_renders_when_disabled(): void
    {
        config(['gdpr.enabled' => false]);
        $this->assertSame('', trim((string) $this->blade('<x-gdpr::banner />')));
    }
}
