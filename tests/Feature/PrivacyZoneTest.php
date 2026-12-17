<?php

namespace BlazingSun\Gdpr\Tests\Feature;

use BlazingSun\Gdpr\Mail\GdprMail;
use BlazingSun\Gdpr\Models\DataRequest;
use BlazingSun\Gdpr\Tests\Fixtures\User;
use BlazingSun\Gdpr\Tests\TestCase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class PrivacyZoneTest extends TestCase
{
    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('gdpr.privacy.index'))->assertRedirect(route('login'));
    }

    public function test_index_shows_data_as_text(): void
    {
        $user = $this->makeUser(['info' => '<img src=x onerror=alert(1)>']);
        $this->actingAs($user)->get(route('gdpr.privacy.index'))
            ->assertOk()
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)
            ->assertDontSee('<img src=x onerror=alert(1)>', false);
    }

    public function test_profile_details_can_be_edited(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->put(route('gdpr.privacy.profile'), [
            'full_name' => 'Ana Anić', 'phone' => '+381 64 123', 'address' => 'Main 1', 'info' => 'Ring twice', 'marketing_opt_in' => '1',
        ])->assertRedirect();
        $user->refresh();
        $this->assertSame('Ana Anić', $user->full_name);
        $this->assertTrue((bool) $user->marketing_opt_in);
        $this->assertNotNull($user->marketing_opt_in_at);

        $this->actingAs($user)->put(route('gdpr.privacy.profile'), ['full_name' => str_repeat('x', 300)])->assertSessionHasErrors('full_name');
        $this->actingAs($user)->put(route('gdpr.privacy.profile'), ['full_name' => 'Ana'])->assertSessionHasNoErrors();
        $this->assertFalse((bool) $user->fresh()->marketing_opt_in);
        $this->assertNull($user->fresh()->marketing_opt_in_at);
    }

    public function test_download_returns_a_zip(): void
    {
        $user = $this->makeUser();
        $response = $this->actingAs($user)->get(route('gdpr.privacy.export'));
        $response->assertOk()->assertDownload();
        $this->assertStringContainsString('.zip', $response->headers->get('content-disposition'));
    }

    public function test_user_can_submit_requests_but_not_erasure(): void
    {
        Mail::fake();
        $user = $this->makeUser();
        $this->actingAs($user)->post(route('gdpr.privacy.requests.store'), ['type' => 'objection', 'details' => 'Stop profiling'])->assertRedirect();
        $request = DataRequest::sole();
        $this->assertSame('received', $request->status);
        $this->assertSame($user->id, $request->user_id);
        $this->assertTrue($request->due_at->equalTo($request->received_at->copy()->addDays(30)));
        Mail::assertSent(GdprMail::class, fn (GdprMail $m) => $m->template === 'request-received');

        $this->actingAs($user)->post(route('gdpr.privacy.requests.store'), ['type' => 'erasure', 'details' => 'x'])->assertSessionHasErrors('type');
    }

    public function test_delete_account_needs_password_and_confirmation(): void
    {
        Mail::fake();
        $user = $this->makeUser();
        $this->actingAs($user)->delete(route('gdpr.privacy.destroy'), ['password' => 'wrong', 'confirm' => '1'])->assertSessionHasErrors('password');
        $this->actingAs($user)->delete(route('gdpr.privacy.destroy'), ['password' => 'secret-password'])->assertSessionHasErrors('confirm');
        $this->assertNotNull(User::find($user->id));

        $this->actingAs($user)->delete(route('gdpr.privacy.destroy'), ['password' => 'secret-password', 'confirm' => '1'])->assertRedirect('/');
        $this->assertNull(User::find($user->id));
        $this->assertGuest();
        Mail::assertSent(GdprMail::class, fn (GdprMail $m) => $m->template === 'account-deleted' && $m->hasTo($user->email));
    }

    public function test_administrators_cannot_delete_their_account(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->delete(route('gdpr.privacy.destroy'), ['password' => 'secret-password', 'confirm' => '1'])->assertForbidden();
        $this->assertNotNull(User::find($admin->id));
    }

    public function test_delete_account_is_rate_limited(): void
    {
        $user = $this->makeUser();
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->delete(route('gdpr.privacy.destroy'), ['password' => 'wrong', 'confirm' => '1']);
        }
        $this->actingAs($user)->delete(route('gdpr.privacy.destroy'), ['password' => 'wrong', 'confirm' => '1'])->assertStatus(429);
    }

    public function test_failing_goodbye_mail_does_not_fail_the_deletion(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down for gone@example.test'));
        Log::spy();
        $user = $this->makeUser(['email' => 'gone@example.test']);

        $this->actingAs($user)->delete(route('gdpr.privacy.destroy'), ['password' => 'secret-password', 'confirm' => '1'])->assertRedirect('/');
        $this->assertNull(User::find($user->id));
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context = []) => ! str_contains($message.json_encode($context), 'gone@example.test'));
    }
}
