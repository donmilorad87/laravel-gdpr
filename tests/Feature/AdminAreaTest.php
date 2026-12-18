<?php

namespace BlazingSun\Gdpr\Tests\Feature;

use BlazingSun\Gdpr\Models\Consent;
use BlazingSun\Gdpr\Models\Policy;
use BlazingSun\Gdpr\Models\ProcessingActivity;
use BlazingSun\Gdpr\Settings;
use BlazingSun\Gdpr\Support\Csv;
use BlazingSun\Gdpr\Tests\TestCase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class AdminAreaTest extends TestCase
{
    private function adminGetRoutes(): array
    {
        return [
            route('gdpr.admin.dashboard'), route('gdpr.admin.requests.index'), route('gdpr.admin.consents.index'),
            route('gdpr.admin.consents.export'), route('gdpr.admin.policies.index'), route('gdpr.admin.processing.index'),
            route('gdpr.admin.processing.create'), route('gdpr.admin.processing.export'), route('gdpr.admin.breaches.index'),
            route('gdpr.admin.settings.edit', 'banner'), route('gdpr.admin.settings.edit', 'compliance'),
            route('gdpr.admin.settings.edit', 'contacts'), route('gdpr.admin.settings.edit', 'retention'),
        ];
    }

    public function test_every_admin_page_needs_the_admin_gate(): void
    {
        $user = $this->makeUser();
        foreach ($this->adminGetRoutes() as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        foreach ($this->adminGetRoutes() as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
        $this->actingAs($user)->post(route('gdpr.admin.retention.run'))->assertForbidden();
        $this->actingAs($user)->put(route('gdpr.admin.settings.update', 'compliance'), ['mode' => 'optout'])->assertForbidden();
    }

    public function test_every_admin_page_renders_for_admins(): void
    {
        $admin = $this->makeAdmin();
        foreach ($this->adminGetRoutes() as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
        $this->actingAs($admin)->get(route('gdpr.admin.settings.edit', 'nope'))->assertNotFound();
    }

    public function test_state_changes_need_csrf(): void
    {
        $admin = $this->makeAdmin();
        $this->app['env'] = 'production'; // the CSRF middleware skips its check while running unit tests
        $response = $this->actingAs($admin)->post(route('gdpr.admin.retention.run'));
        $this->app['env'] = 'testing';
        $response->assertStatus(419);
    }

    public function test_csv_values_are_formula_safe(): void
    {
        $this->assertSame("'=SUM(A1)", Csv::safe('=SUM(A1)'));
        $this->assertSame("'+1", Csv::safe('+1'));
        $this->assertSame("'-1", Csv::safe('-1'));
        $this->assertSame("'@cmd", Csv::safe('@cmd'));
        $this->assertSame("'\tx", Csv::safe("\tx"));
        $this->assertSame("'\rx", Csv::safe("\rx"));
        $this->assertSame('plain', Csv::safe('plain'));
        $this->assertSame('', Csv::safe(null));
    }

    public function test_consent_log_search_detail_and_csv(): void
    {
        $admin = $this->makeAdmin();
        $consent = Consent::create([
            'consent_id' => (string) Str::uuid(), 'user_id' => $admin->id, 'action' => 'save', 'services' => ['consent'],
            'categories' => ['necessary'], 'consent_version' => 1, 'page' => '=HYPERLINK("x")', 'user_agent' => 'UA',
        ]);
        Consent::create(['consent_id' => (string) Str::uuid(), 'action' => 'reject_all', 'services' => ['consent'], 'categories' => ['necessary'], 'consent_version' => 1]);

        $this->actingAs($admin)->get(route('gdpr.admin.consents.index', ['q' => $consent->consent_id]))->assertOk()->assertSee($consent->consent_id);
        $this->actingAs($admin)->get(route('gdpr.admin.consents.index', ['q' => $admin->email]))->assertOk()->assertSee($consent->consent_id);
        $this->actingAs($admin)->get(route('gdpr.admin.consents.show', $consent))->assertOk()->assertSee($consent->consent_id);

        $csv = $this->actingAs($admin)->get(route('gdpr.admin.consents.export'))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\u{FEFF}", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertSame(3, substr_count(trim($csv), "\n") + 1);
    }

    public function test_settings_are_validated_and_saved(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->put(route('gdpr.admin.settings.update', 'compliance'), [
            'mode' => 'optout', 'respect_gpc' => '1', 'consent_mode' => '1', 'block_external' => '0', 'cookie_days' => 400, 'minimum_age' => 16,
        ])->assertSessionHasErrors('cookie_days');
        $version = app(Settings::class)->banner()['consent_version'];
        $this->actingAs($admin)->put(route('gdpr.admin.settings.update', 'compliance'), [
            'mode' => 'optout', 'respect_gpc' => '1', 'consent_mode' => '1', 'cookie_days' => 30, 'minimum_age' => 13, 'reconsent' => '1',
        ])->assertRedirect();
        $banner = app(Settings::class)->banner();
        $this->assertSame('optout', $banner['mode']);
        $this->assertFalse($banner['block_external']);
        $this->assertSame(30, $banner['cookie_days']);
        $this->assertSame($version + 1, $banner['consent_version']);
        $this->assertSame(13, app(Settings::class)->retention()['minimum_age']);

        // The consent proof must outlive the cookie it backs.
        $this->actingAs($admin)->put(route('gdpr.admin.settings.update', 'retention'), [
            'consent_months' => 1, 'closed_request_months' => 36, 'inactive_warning_days' => 30,
        ])->assertRedirect();
        $this->actingAs($admin)->put(route('gdpr.admin.settings.update', 'compliance'), [
            'mode' => 'optin', 'cookie_days' => 31, 'minimum_age' => 16,
        ])->assertSessionHasErrors('cookie_days');
        $this->actingAs($admin)->put(route('gdpr.admin.settings.update', 'compliance'), [
            'mode' => 'optin', 'cookie_days' => 180, 'minimum_age' => 16,
        ])->assertSessionHasErrors('cookie_days');
        $this->actingAs($admin)->put(route('gdpr.admin.settings.update', 'retention'), [
            'consent_months' => 6, 'closed_request_months' => 36, 'inactive_warning_days' => 30,
        ])->assertRedirect();
        $this->actingAs($admin)->put(route('gdpr.admin.settings.update', 'compliance'), [
            'mode' => 'optin', 'cookie_days' => 181, 'minimum_age' => 16,
        ])->assertSessionHasErrors('cookie_days');
        $this->actingAs($admin)->put(route('gdpr.admin.settings.update', 'compliance'), [
            'mode' => 'optin', 'cookie_days' => 120, 'minimum_age' => 16,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($admin)->put(route('gdpr.admin.settings.update', 'retention'), [
            'consent_months' => 3, 'closed_request_months' => 36, 'inactive_warning_days' => 30,
        ])->assertSessionHasErrors('consent_months');

        $this->actingAs($admin)->put(route('gdpr.admin.settings.update', 'contacts'), ['dpo_email' => 'not-email'])->assertSessionHasErrors('dpo_email');
        $this->actingAs($admin)->put(route('gdpr.admin.settings.update', 'contacts'), ['dpo_email' => 'dpo@site.test', 'authority_url' => 'https://authority.test'])->assertRedirect();
        $this->assertSame('dpo@site.test', app(Settings::class)->contacts()['dpo_email']);
    }

    public function test_banner_settings_save_categories_and_services(): void
    {
        $admin = $this->makeAdmin();
        $categories = collect(app(Settings::class)->banner()['categories'])->values()->all();
        $this->actingAs($admin)->put(route('gdpr.admin.settings.update', 'banner'), [
            'text' => 'We use cookies.', 'position' => 'corner', 'categories' => $categories,
            'services' => [
                ['key' => 'ga', 'name' => 'Google Analytics', 'category' => 'statistics', 'provider' => 'Google', 'purpose' => 'Stats', 'duration' => '2y', 'cookies' => '_ga*', 'block' => 'googletagmanager.com', 'script' => '<script>gtag()</script>'],
                ['key' => '', 'name' => ''],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $banner = app(Settings::class)->banner();
        $this->assertSame('corner', $banner['position']);
        $this->assertSame('ga', $banner['services'][0]['key']);
        $this->assertSame('<script>gtag()</script>', $banner['services'][0]['script']);

        $this->actingAs($admin)->put(route('gdpr.admin.settings.update', 'banner'), [
            'position' => 'bottom', 'categories' => $categories,
            'services' => [['key' => 'ga', 'name' => 'GA', 'category' => 'nope']],
        ])->assertSessionHasErrors('services.0.category');
        $this->actingAs($admin)->put(route('gdpr.admin.settings.update', 'banner'), [
            'position' => 'bottom', 'categories' => $categories,
            'services' => [['key' => 'session', 'name' => 'Dup', 'category' => 'statistics']],
        ])->assertSessionHasErrors('services.0.key');
    }

    public function test_scripts_need_the_scripts_gate(): void
    {
        config(['gdpr.gates.scripts' => 'super-admin']);
        Gate::define('super-admin', fn () => false);
        $admin = $this->makeAdmin();
        $categories = collect(app(Settings::class)->banner()['categories'])->values()->all();
        $this->actingAs($admin)->put(route('gdpr.admin.settings.update', 'banner'), [
            'position' => 'bottom', 'categories' => $categories,
            'services' => [['key' => 'ga', 'name' => 'GA', 'category' => 'statistics', 'script' => '<script>evil()</script>']],
        ])->assertRedirect();
        $this->assertSame('', app(Settings::class)->banner()['services'][0]['script'] ?? '');
    }

    public function test_without_the_scripts_gate_a_scripted_service_cannot_move_to_necessary(): void
    {
        $categories = collect(app(Settings::class)->banner()['categories'])->values()->all();
        app(Settings::class)->saveBanner(['services' => [['key' => 'ga', 'name' => 'GA', 'category' => 'statistics', 'script' => '<script>gtag()</script>']]]);
        config(['gdpr.gates.scripts' => 'super-admin']);
        Gate::define('super-admin', fn () => false);

        // necessary scripts print without consent; only the scripts gate may put one there.
        $this->actingAs($this->makeAdmin())->put(route('gdpr.admin.settings.update', 'banner'), [
            'position' => 'bottom', 'categories' => $categories,
            'services' => [['key' => 'ga', 'name' => 'GA', 'category' => 'necessary']],
        ])->assertSessionHasErrors('services.0.category');
        $this->assertSame('statistics', app(Settings::class)->banner()['services'][0]['category']);
    }

    public function test_policies_publish_versions(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->post(route('gdpr.admin.policies.store'), ['document' => 'privacy', 'title' => 'Privacy', 'url' => 'https://site.test/privacy'])->assertRedirect();
        $this->actingAs($admin)->post(route('gdpr.admin.policies.store'), ['document' => 'privacy', 'title' => 'Privacy', 'body' => 'Text', 'summary_of_changes' => 'New processor'])->assertRedirect();
        $this->actingAs($admin)->post(route('gdpr.admin.policies.store'), ['document' => 'other', 'title' => 'X', 'url' => 'https://x.test'])->assertSessionHasErrors('document');
        $this->actingAs($admin)->post(route('gdpr.admin.policies.store'), ['document' => 'terms', 'title' => 'X'])->assertSessionHasErrors('url');
        $this->assertSame([1, 2], Policy::where('document', 'privacy')->orderBy('version')->pluck('version')->all());
    }

    public function test_processing_register_crud_and_csv(): void
    {
        $admin = $this->makeAdmin();
        $this->assertSame(6, ProcessingActivity::count(), 'seeded');
        $this->actingAs($admin)->post(route('gdpr.admin.processing.store'), ['name' => 'Newsletter', 'purpose' => 'Mailing', 'legal_basis' => 'legitimate_interests', 'role' => 'controller'])
            ->assertSessionHasErrors('legitimate_interest');
        $this->actingAs($admin)->post(route('gdpr.admin.processing.store'), ['name' => '@Newsletter', 'purpose' => 'Mailing', 'legal_basis' => 'consent', 'role' => 'controller'])->assertRedirect();
        $activity = ProcessingActivity::where('name', '@Newsletter')->sole();
        $this->actingAs($admin)->get(route('gdpr.admin.processing.edit', $activity))->assertOk();
        $this->actingAs($admin)->put(route('gdpr.admin.processing.update', $activity), ['name' => '@Newsletter', 'purpose' => 'Weekly', 'legal_basis' => 'consent', 'role' => 'processor'])->assertRedirect();
        $this->assertSame('processor', $activity->fresh()->role);
        $csv = $this->actingAs($admin)->get(route('gdpr.admin.processing.export'))->streamedContent();
        $this->assertStringContainsString("'@Newsletter", $csv);
        $this->actingAs($admin)->delete(route('gdpr.admin.processing.destroy', $activity))->assertRedirect();
        $this->assertSame(6, ProcessingActivity::count());
    }
}
