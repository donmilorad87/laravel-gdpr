<?php

namespace BlazingSun\Gdpr\Tests\Feature;

use BlazingSun\Gdpr\Facades\Gdpr;
use BlazingSun\Gdpr\Models\Policy;
use BlazingSun\Gdpr\Tests\Fixtures\Staff;
use BlazingSun\Gdpr\Tests\Fixtures\User;
use BlazingSun\Gdpr\Tests\TestCase;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Mail;

/** Hosts with a second guard (admins in their own table) and "remember me" logins. */
class OtherGuardsTest extends TestCase
{
    public function test_a_login_on_another_guard_does_not_touch_that_model(): void
    {
        $staff = Staff::find($this->makeUser()->id);

        event(new Login('admin', $staff, false));

        $this->assertNull(User::find($staff->id)->gdpr_last_seen_at);
    }

    public function test_a_login_of_a_user_restarts_the_inactivity_clock(): void
    {
        $user = $this->makeUser();

        event(new Login('web', $user, false));

        $this->assertNotNull($user->fresh()->gdpr_last_seen_at);
    }

    public function test_only_user_model_accounts_are_asked_to_reconsent(): void
    {
        Policy::publish(['document' => 'terms', 'title' => 'Terms', 'url' => 'https://site.test/terms', 'requires_reconsent' => true]);
        $user = $this->makeUser();

        $this->assertTrue(Gdpr::needsReconsent($user));
        $this->assertFalse(Gdpr::needsReconsent(Staff::find($user->id)));
    }

    public function test_administrators_are_never_asked_to_reconsent(): void
    {
        Policy::publish(['document' => 'terms', 'title' => 'Terms', 'url' => 'https://site.test/terms', 'requires_reconsent' => true]);

        $this->assertFalse(Gdpr::needsReconsent($this->makeAdmin())); // they run the site; they do not use it
    }

    public function test_deleting_an_account_signed_in_with_remember_me_does_not_bring_it_back(): void
    {
        Mail::fake();
        $user = $this->makeUser(['remember_token' => 'remembered-token']);

        $this->actingAs($user)->delete(route('gdpr.privacy.destroy'), ['password' => 'secret-password', 'confirm' => '1'])->assertRedirect('/');

        $this->assertNull(User::find($user->id));
        $this->assertGuest();
    }
}
