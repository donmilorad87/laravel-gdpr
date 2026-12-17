<?php

namespace BlazingSun\Gdpr\Tests\Unit;

use BlazingSun\Gdpr\Blocking\HtmlBlocker;
use BlazingSun\Gdpr\Settings;
use BlazingSun\Gdpr\Tests\TestCase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use RuntimeException;

class HtmlBlockerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app(Settings::class)->saveBanner(['services' => [
            ['key' => 'ga', 'name' => 'GA', 'category' => 'statistics', 'cookies' => '_ga*', 'block' => 'googletagmanager.com'],
            ['key' => 'fonts', 'name' => 'Google Fonts', 'category' => 'third_party', 'cookies' => '', 'block' => 'fonts.googleapis.com'],
            ['key' => 'pixel', 'name' => 'Pixel', 'category' => 'marketing', 'cookies' => '', 'block' => 'facebook.com/tr'],
        ]]);
    }

    private function transform(string $body): string
    {
        return app(HtmlBlocker::class)->transform("<!DOCTYPE html><html><head></head><body>{$body}</body></html>", 'site.test');
    }

    public function test_external_script_matching_a_service_is_held(): void
    {
        $out = $this->transform('<script src="https://www.googletagmanager.com/gtag/js?id=G-1" async></script>');
        $this->assertStringContainsString('type="text/plain"', $out);
        $this->assertStringContainsString('data-gdpr-src="https://www.googletagmanager.com/gtag/js?id=G-1"', $out);
        $this->assertStringContainsString('data-gdpr-consent="ga"', $out);
        $this->assertStringNotContainsString(' src="https://www.googletagmanager', $out);
    }

    public function test_other_origin_script_and_iframe_fall_back_to_third_party(): void
    {
        $out = $this->transform('<script src="https://cdn.other.test/x.js"></script><iframe src="https://player.vimeo.com/v/1"></iframe>');
        $this->assertSame(2, substr_count($out, 'data-gdpr-consent="third_party"'));
        $this->assertStringContainsString('<iframe data-gdpr-src="https://player.vimeo.com/v/1"', $out);
    }

    public function test_same_origin_and_relative_scripts_are_untouched(): void
    {
        $html = '<script src="/build/app.js"></script><script src="https://site.test/a.js"></script><script>var a = "<b>";</script>';
        $out = $this->transform($html);
        $this->assertStringNotContainsString('data-gdpr', $out);
        $this->assertStringContainsString('var a = "<b>";', $out);
    }

    public function test_block_external_off_only_blocks_listed_services(): void
    {
        app(Settings::class)->saveBanner(['block_external' => false]);
        $out = $this->transform('<script src="https://cdn.other.test/x.js"></script><script src="https://www.googletagmanager.com/gtag.js"></script>');
        $this->assertSame(1, substr_count($out, 'data-gdpr-consent='));
    }

    public function test_tracking_pixels_and_service_stylesheets_are_held(): void
    {
        $out = $this->transform(
            '<img src="https://ads.other.test/p.gif" width="1" height="1">'
            .'<img src="https://www.facebook.com/tr?id=1" width="300" height="200">'
            .'<img src="https://images.other.test/photo.jpg" width="300" height="200">'
            .'<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=X">'
            .'<link rel="preconnect" href="https://fonts.googleapis.com">'
            .'<link rel="stylesheet" href="/build/app.css">'
        );
        $this->assertSame(2, preg_match_all('/<img[^>]*data-gdpr-src=/', $out));
        $this->assertStringContainsString('data-gdpr-consent="pixel"', $out);
        $this->assertStringContainsString('src="https://images.other.test/photo.jpg"', $out);
        $this->assertSame(2, substr_count($out, 'data-gdpr-href="https://fonts.googleapis.com'));
        $this->assertStringContainsString('href="/build/app.css"', $out);
    }

    public function test_tagged_inline_scripts_templates_and_ignored_elements_are_left_alone(): void
    {
        $html = '<script type="text/plain" data-gdpr-consent="statistics">track()</script>'
            .'<template data-gdpr-consent="ga"><script src="https://www.googletagmanager.com/a.js"></script></template>'
            .'<script src="https://cdn.other.test/needed.js" data-gdpr-ignore></script>';
        $out = $this->transform($html);
        $this->assertStringContainsString('<script type="text/plain" data-gdpr-consent="statistics">track()</script>', $out);
        $this->assertStringContainsString('<script src="https://www.googletagmanager.com/a.js"></script>', $out);
        $this->assertStringContainsString('src="https://cdn.other.test/needed.js"', $out);
    }

    public function test_necessary_service_is_not_blocked(): void
    {
        app(Settings::class)->saveBanner(['services' => [
            ['key' => 'captcha', 'name' => 'Captcha', 'category' => 'necessary', 'cookies' => '', 'block' => 'captcha.test'],
        ]]);
        $out = $this->transform('<script src="https://captcha.test/api.js"></script>');
        $this->assertStringNotContainsString('data-gdpr', $out);
    }

    public function test_middleware_only_transforms_html_responses(): void
    {
        $this->get('/page')->assertOk()->assertSee('data-gdpr-consent="ga"', false)->assertSee('data-gdpr-consent="third_party"', false)
            ->assertDontSee('<script src="https://www.googletagmanager.com', false);

        Route::middleware('web')->get('/json', fn () => ['src' => '<script src="https://x.test/a.js"></script>']);
        $this->getJson('/json')->assertExactJson(['src' => '<script src="https://x.test/a.js"></script>']);
    }

    public function test_middleware_is_a_no_op_when_disabled(): void
    {
        config(['gdpr.enabled' => false]);
        $this->get('/page')->assertOk()->assertSee('<script src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>', false);
    }

    public function test_urls_browsers_resolve_to_another_host_are_external(): void
    {
        $urls = ['https:\\\\evil.com/x.js', '/\\evil.com/x.js', '\\\\evil.com/x.js', "ht\ttps://evil.com/x.js", 'https://evil.com\\@site.test/',
            "//ev\nil.com/x.js", 'http:/evil.com/x.js', 'https:///evil.com/x.js', 'https://site.test@evil.com/x.js'];
        foreach ($urls as $url) {
            $out = $this->transform('<script src="'.htmlspecialchars($url).'"></script>');
            $this->assertStringContainsString('data-gdpr-consent="third_party"', $out, $url);
        }
        $out = $this->transform('<script src="//site.test/a.js"></script><script src="//cdn.site.test/a.js"></script><script src="https://site.test:8443/a.js"></script>');
        $this->assertStringNotContainsString('data-gdpr', $out);
    }

    public function test_external_scripts_and_iframes_are_blocked_past_the_element_cap(): void
    {
        $out = $this->transform(str_repeat('<img src="/a.png">', 2100).'<script src="https://cdn.other.test/x.js"></script><iframe src="https://player.vimeo.com/v/1"></iframe>');
        $this->assertSame(2, substr_count($out, 'data-gdpr-consent="third_party"'));
    }

    public function test_media_embeds_objects_and_srcsets_are_held(): void
    {
        $out = $this->transform(
            '<img src="https://www.facebook.com/tr?id=1" srcset="https://www.facebook.com/tr?id=1&amp;x=2 2x" width="1" height="1">'
            .'<img srcset="https://ads.other.test/p.gif 1x, https://ads.other.test/p2.gif 2x" width="1" height="1">'
            .'<video src="https://cdn.other.test/v.mp4"></video>'
            .'<audio controls><source src="https://cdn.other.test/a.mp3"></audio>'
            .'<embed src="https://cdn.other.test/e.swf"><object data="https://cdn.other.test/o.swf"></object>'
            .'<picture><source srcset="https://images.other.test/p.webp"><img src="https://images.other.test/p.jpg" width="300" height="200"></picture>'
            .'<video src="/local.mp4"></video>'
        );
        $this->assertStringContainsString('data-gdpr-srcset="https://www.facebook.com/tr?id=1&amp;x=2 2x"', $out);
        $this->assertStringContainsString('data-gdpr-srcset="https://ads.other.test/p.gif 1x, https://ads.other.test/p2.gif 2x"', $out);
        $this->assertStringNotContainsString(' srcset="https://www.facebook', $out);
        $this->assertStringContainsString('<video data-gdpr-src="https://cdn.other.test/v.mp4"', $out);
        $this->assertStringContainsString('<source data-gdpr-src="https://cdn.other.test/a.mp3"', $out);
        $this->assertStringContainsString('<embed data-gdpr-src="https://cdn.other.test/e.swf"', $out);
        $this->assertStringContainsString('<object data-gdpr-data="https://cdn.other.test/o.swf"', $out);
        // Ordinary pictures are not tracking: only listed services hold them.
        $this->assertStringContainsString('<source srcset="https://images.other.test/p.webp">', $out);
        $this->assertStringContainsString('<video src="/local.mp4">', $out);
    }

    public function test_middleware_fails_closed_when_blocking_throws(): void
    {
        $this->partialMock(HtmlBlocker::class, fn ($mock) => $mock->shouldReceive('transform')->andThrow(new RuntimeException('parser broke')));
        Log::spy();
        Route::middleware('web')->get('/raw', fn () => response('<html><body><script type="module" src="https://cdn.other.test/x.js"></script>'
            .'<script src="/app.js"></script><iframe src=\'https://player.vimeo.com/v/1\'></iframe><SCRIPT/SRC="//evil.test/y.js"></SCRIPT></body></html>'))->name('raw');

        $out = $this->get('/raw?email=someone@example.test')->assertOk()->getContent();

        $this->assertStringContainsString('<script type="text/plain" type="module" data-gdpr-src="https://cdn.other.test/x.js">', $out);
        $this->assertStringContainsString('<script src="/app.js">', $out);
        $this->assertStringContainsString("<iframe data-gdpr-src='https://player.vimeo.com/v/1'>", $out);
        $this->assertStringContainsString('<SCRIPT type="text/plain"/data-gdpr-src="//evil.test/y.js">', $out);
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => $context['route'] === 'raw' && ! str_contains(json_encode($context), 'example.test'));
    }

    public function test_middleware_can_be_configured_to_fail_open(): void
    {
        config(['gdpr.blocking.fail_open' => true]);
        $this->partialMock(HtmlBlocker::class, fn ($mock) => $mock->shouldReceive('transform')->andThrow(new RuntimeException('parser broke')));
        Route::middleware('web')->get('/raw', fn () => response('<html><body><script src="https://cdn.other.test/x.js"></script></body></html>'));

        $this->get('/raw')->assertOk()->assertSee('<script src="https://cdn.other.test/x.js"></script>', false);
    }
}
