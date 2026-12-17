<?php

namespace BlazingSun\Gdpr\Tests\Feature;

use BlazingSun\Gdpr\Mail\GdprMail;
use BlazingSun\Gdpr\Models\DataRequest;
use BlazingSun\Gdpr\Requests\RequestManager;
use BlazingSun\Gdpr\Settings;
use BlazingSun\Gdpr\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class GuestRequestTest extends TestCase
{
    private function submit(array $overrides = [])
    {
        return $this->post(route('gdpr.request.store'), $overrides + [
            'type' => 'access', 'email' => 'guest@example.test', 'name' => 'Guest', 'details' => 'What do you hold?', 'privacy_notice' => '1',
        ]);
    }

    public function test_form_is_public(): void
    {
        $this->get(route('gdpr.request.create'))->assertOk()->assertSee(__('Privacy request'));
    }

    public function test_submission_is_unverified_and_emails_a_hashed_single_use_token(): void
    {
        Mail::fake();
        app(Settings::class)->save('contacts', ['notification_emails' => 'dpo@example.test']);
        $this->submit()->assertRedirect();

        $request = DataRequest::sole();
        $this->assertSame('unverified', $request->status);
        $this->assertNull($request->received_at);
        $token = null;
        Mail::assertSent(GdprMail::class, function (GdprMail $m) use (&$token) {
            $token = $m->data['token'] ?? null;

            return $m->template === 'request-verification' && $m->hasTo('guest@example.test');
        });
        $this->assertSame(hash('sha256', $token), $request->verify_token_hash);

        $this->get(route('gdpr.request.verify', $token))->assertOk();
        $request->refresh();
        $this->assertSame('received', $request->status);
        $this->assertNull($request->verify_token_hash);
        $this->assertTrue($request->due_at->equalTo($request->received_at->copy()->addDays(30)));
        Mail::assertSent(GdprMail::class, fn (GdprMail $m) => $m->template === 'request-received' && $m->hasTo('guest@example.test'));
        Mail::assertSent(GdprMail::class, fn (GdprMail $m) => $m->template === 'request-new' && $m->hasTo('dpo@example.test'));

        // Single use.
        $this->get(route('gdpr.request.verify', $token))->assertNotFound();
    }

    public function test_token_expires_after_48_hours(): void
    {
        Mail::fake();
        $this->submit();
        $token = null;
        Mail::assertSent(GdprMail::class, function (GdprMail $m) use (&$token) {
            $token = $m->data['token'] ?? $token;

            return true;
        });
        $this->travel(49)->hours();
        $this->get(route('gdpr.request.verify', $token))->assertNotFound();
        $this->assertSame('unverified', DataRequest::sole()->status);
    }

    public function test_validation(): void
    {
        $this->submit(['type' => 'hack'])->assertSessionHasErrors('type');
        $this->submit(['email' => 'not-an-email'])->assertSessionHasErrors('email');
        $this->submit(['privacy_notice' => null])->assertSessionHasErrors('privacy_notice');
        $this->assertSame(0, DataRequest::count());
    }

    public function test_rate_limit_3_per_hour_per_ip_and_per_email(): void
    {
        Mail::fake();
        for ($i = 0; $i < 3; $i++) {
            $this->submit()->assertRedirect();
        }
        $this->submit()->assertStatus(429);
        // Same e-mail from another IP is still limited.
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->post(route('gdpr.request.store'), [
            'type' => 'access', 'email' => 'guest@example.test', 'name' => 'G', 'details' => 'x', 'privacy_notice' => '1',
        ])->assertStatus(429);
    }

    public function test_concurrent_verification_proceeds_only_once(): void
    {
        Mail::fake();
        [$request, $token] = app(RequestManager::class)->createGuest(['type' => 'access', 'email' => 'guest@example.test', 'name' => 'G', 'details' => 'x']);
        // Another click verifies the row between this request's read and its write.
        $raced = false;
        DB::listen(function ($query) use (&$raced, $request) {
            if (! $raced && str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'verify_token_hash')) {
                $raced = true;
                DataRequest::whereKey($request->id)->update(['status' => 'received', 'verify_token_hash' => null]);
            }
        });

        $this->assertNull(app(RequestManager::class)->verify($token));
        Mail::assertNotSent(GdprMail::class, fn (GdprMail $m) => $m->template === 'request-received');
        $this->assertSame(['created'], $request->events()->pluck('event')->all());
    }
}
