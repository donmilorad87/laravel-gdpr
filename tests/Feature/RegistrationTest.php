<?php

namespace BlazingSun\Gdpr\Tests\Feature;

use BlazingSun\Gdpr\Facades\Gdpr;
use BlazingSun\Gdpr\Models\Acceptance;
use BlazingSun\Gdpr\Models\Policy;
use BlazingSun\Gdpr\Settings;
use BlazingSun\Gdpr\Tests\TestCase;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;

class RegistrationTest extends TestCase
{
    private function publish(string $document, bool $reconsent = false): Policy
    {
        return Policy::publish(['document' => $document, 'title' => ucfirst($document), 'url' => 'https://site.test/'.$document, 'requires_reconsent' => $reconsent]);
    }

    public function test_rules_require_terms_and_age_and_leave_marketing_optional(): void
    {
        $rules = Gdpr::registrationRules();
        $this->assertTrue(Validator::make(['gdpr_terms' => '1', 'gdpr_age' => '1'], $rules)->passes());
        $this->assertTrue(Validator::make(['gdpr_terms' => '1', 'gdpr_age' => '1', 'gdpr_marketing' => '1'], $rules)->passes());
        $errors = Validator::make([], $rules)->errors();
        $this->assertTrue($errors->has('gdpr_terms'));
        $this->assertTrue($errors->has('gdpr_age'));
    }

    public function test_component_renders_versions_and_minimum_age_unticked(): void
    {
        $this->publish('terms');
        $this->publish('terms');
        $this->publish('privacy');
        app(Settings::class)->save('retention', ['minimum_age' => 18]);
        $html = (string) $this->blade('<x-gdpr::registration-consents />');
        $this->assertStringContainsString('(v2)', $html);
        $this->assertStringContainsString('(v1)', $html);
        $this->assertStringContainsString('18', $html);
        $this->assertStringNotContainsString('checked', $html);
    }

    public function test_record_registration_stores_acceptances_and_marketing(): void
    {
        $this->publish('terms');
        $this->publish('privacy');
        $user = $this->makeUser();
        Route::post('/register-test', function (Request $request) use ($user) {
            $request->validate(Gdpr::registrationRules());
            Gdpr::recordRegistration($user, $request);

            return 'ok';
        })->middleware('web');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->withoutMiddleware(PreventRequestForgery::class)
            ->post('/register-test', ['gdpr_terms' => '1', 'gdpr_age' => '1', 'gdpr_marketing' => '1'])->assertOk();

        $rows = Acceptance::where('user_id', $user->id)->orderBy('document')->get();
        $this->assertSame(['age', 'privacy', 'terms'], $rows->pluck('document')->all());
        $this->assertSame([16, 1, 1], $rows->pluck('version')->all(), 'age row stores the minimum age declared');
        $this->assertSame('203.0.113.0', $rows->first()->ip);
        $user->refresh();
        $this->assertTrue((bool) $user->marketing_opt_in);
        $this->assertNotNull($user->marketing_opt_in_at);
        $this->assertFalse(Gdpr::needsReconsent($user));
    }

    public function test_new_policy_requiring_reconsent_shows_blocking_notice_until_accepted(): void
    {
        $this->publish('privacy');
        $user = $this->makeUser();
        Gdpr::recordAcceptance($user, request(), ['privacy']);
        $this->assertFalse(Gdpr::needsReconsent($user));

        $this->publish('privacy');
        $this->assertFalse(Gdpr::needsReconsent($user), 'minor update without re-consent');

        $version = app(Settings::class)->banner()['consent_version'];
        $this->publish('privacy', true);
        $this->assertSame($version + 1, app(Settings::class)->banner()['consent_version']);
        $this->assertTrue(Gdpr::needsReconsent($user));

        $this->actingAs($user)->get('/page')->assertSee('data-gdpr-reconsent', false);
        $this->actingAs($user)->post(route('gdpr.privacy.reconsent'), [])->assertSessionHasErrors('accept');
        $this->actingAs($user)->post(route('gdpr.privacy.reconsent'), ['accept' => '1'])->assertRedirect();
        $this->assertFalse(Gdpr::needsReconsent($user->fresh()));
        $this->actingAs($user)->get('/page')->assertDontSee('data-gdpr-reconsent', false);
    }
}
