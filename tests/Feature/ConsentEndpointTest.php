<?php

namespace BlazingSun\Gdpr\Tests\Feature;

use BlazingSun\Gdpr\Consent\ConsentSigner;
use BlazingSun\Gdpr\Consent\ConsentState;
use BlazingSun\Gdpr\Models\Consent;
use BlazingSun\Gdpr\Settings;
use BlazingSun\Gdpr\Tests\TestCase;

class ConsentEndpointTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app(Settings::class)->saveBanner(['services' => [
            ['key' => 'ga', 'name' => 'GA', 'category' => 'statistics', 'cookies' => '_ga*', 'block' => 'googletagmanager.com'],
        ]]);
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'action' => 'save',
            'services' => ['ga'],
            'consent_version' => app(Settings::class)->banner()['consent_version'],
            'banner_hash' => str_repeat('a', 64),
            'page' => '/galleries/x?secret=1',
        ];
    }

    public function test_save_logs_proof_and_returns_signed_id(): void
    {
        $response = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.23'])
            ->withHeader('User-Agent', str_repeat('U', 300))
            ->postJson(route('gdpr.consent'), $this->payload());

        $response->assertOk()->assertJsonStructure(['consent_id', 'signature', 'services', 'consent_version', 'issued_at']);
        $row = Consent::sole();
        $this->assertSame($response->json('consent_id'), $row->consent_id);
        $this->assertSame(['consent', 'ga', 'session'], $row->services);
        $this->assertSame(['necessary', 'statistics'], $row->categories);
        $this->assertSame('198.51.100.0', $row->ip);
        $this->assertSame(255, strlen($row->user_agent));
        $this->assertSame('/galleries/x', $row->page);
        $this->assertSame('save', $row->action);
        $this->assertSame(
            app(ConsentSigner::class)->sign($row->consent_id, $row->consent_version, $row->services, $response->json('issued_at')),
            $response->json('signature'),
        );
    }

    public function test_is_csrf_exempt_and_records_logged_in_user(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->post(route('gdpr.consent'), $this->payload(), ['Accept' => 'application/json'])->assertOk();
        $this->assertSame($user->id, Consent::sole()->user_id);
    }

    public function test_accept_all_and_reject_all_ignore_posted_services(): void
    {
        $this->postJson(route('gdpr.consent'), $this->payload(['action' => 'accept_all', 'services' => []]))->assertOk();
        $this->postJson(route('gdpr.consent'), $this->payload(['action' => 'reject_all', 'services' => ['ga']]))->assertOk();
        [$accept, $reject] = Consent::orderBy('id')->get()->all();
        $this->assertSame(['consent', 'ga', 'language', 'session', 'theme'], $accept->services);
        $this->assertSame(['necessary', 'preferences', 'statistics'], $accept->categories);
        $this->assertSame(['consent', 'session'], $reject->services);
    }

    public function test_gpc_and_withdraw_actions_are_logged(): void
    {
        $this->postJson(route('gdpr.consent'), $this->payload(['action' => 'gpc', 'services' => ['ga']]))->assertOk();
        $this->postJson(route('gdpr.consent'), $this->payload(['action' => 'withdraw', 'services' => []]))->assertOk();
        $this->assertSame(['gpc', 'withdraw'], Consent::orderBy('id')->pluck('action')->all());
        $this->assertSame(['consent', 'session'], Consent::where('action', 'gpc')->value('services'));
    }

    public function test_validation_rejects_unknown_keys_actions_and_old_versions(): void
    {
        $this->postJson(route('gdpr.consent'), $this->payload(['services' => ['evil']]))->assertStatus(422);
        $this->postJson(route('gdpr.consent'), $this->payload(['action' => 'hack']))->assertStatus(422);
        $this->postJson(route('gdpr.consent'), $this->payload(['consent_version' => 999]))->assertStatus(422);
        $this->postJson(route('gdpr.consent'), $this->payload(['banner_hash' => '<script>']))->assertStatus(422);
        $this->assertSame(0, Consent::count());
    }

    public function test_body_over_4kb_is_refused(): void
    {
        $this->postJson(route('gdpr.consent'), $this->payload(['page' => '/'.str_repeat('a', 5000)]))->assertStatus(413);
        $this->assertSame(0, Consent::count());
    }

    public function test_rate_limit_is_10_per_minute_per_ip(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson(route('gdpr.consent'), $this->payload())->assertOk();
        }
        $this->postJson(route('gdpr.consent'), $this->payload())->assertStatus(429);
    }

    public function test_rate_limit_counts_an_ipv6_64_as_one_client(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::'.dechex($i)])->postJson(route('gdpr.consent'), $this->payload())->assertOk();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2:ffff::1'])->postJson(route('gdpr.consent'), $this->payload())->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:3::1'])->postJson(route('gdpr.consent'), $this->payload())->assertOk();
    }

    public function test_signed_cookie_is_trusted_by_the_server(): void
    {
        $id = $this->postJson(route('gdpr.consent'), $this->payload())->json('consent_id');
        $row = Consent::sole();
        $cookie = app(ConsentSigner::class)->cookieValue($id, $row->consent_version, $row->services, time());

        $state = $this->app->make(ConsentState::class)->fromCookie($cookie);
        $this->assertTrue($state->has('ga'));
        $this->assertTrue($state->has('statistics'));
        $this->assertFalse($state->has('marketing'));

        app(Settings::class)->bumpConsentVersion();
        $this->assertFalse($this->app->make(ConsentState::class)->fromCookie($cookie)->decided());
    }
}
