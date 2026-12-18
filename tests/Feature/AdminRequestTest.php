<?php

namespace BlazingSun\Gdpr\Tests\Feature;

use BlazingSun\Gdpr\Mail\GdprMail;
use BlazingSun\Gdpr\Models\DataRequest;
use BlazingSun\Gdpr\Requests\RequestManager;
use BlazingSun\Gdpr\Tests\Fixtures\User;
use BlazingSun\Gdpr\Tests\TestCase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AdminRequestTest extends TestCase
{
    private function received(?User $user = null): DataRequest
    {
        $user ??= $this->makeUser();

        return app(RequestManager::class)->createForUser($user, 'access', 'Give me my data');
    }

    public function test_lifecycle_start_note_extend_complete_with_timeline(): void
    {
        Mail::fake();
        $admin = $this->makeAdmin();
        $request = $this->received();

        $this->actingAs($admin)->post(route('gdpr.admin.requests.action', [$request, 'start']))->assertRedirect();
        $this->assertSame('in_progress', $request->fresh()->status);

        $this->actingAs($admin)->post(route('gdpr.admin.requests.action', [$request, 'note']), ['note' => 'Checked logs'])->assertRedirect();

        $this->actingAs($admin)->post(route('gdpr.admin.requests.action', [$request, 'extend']), ['days' => 60])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(route('gdpr.admin.requests.action', [$request, 'extend']), ['days' => 61, 'reason' => 'Complex'])->assertSessionHasErrors('days');
        $this->actingAs($admin)->post(route('gdpr.admin.requests.action', [$request, 'extend']), ['days' => 60, 'reason' => 'Complex'])->assertRedirect();
        $request->refresh();
        $this->assertSame('extended', $request->status);
        $this->assertTrue($request->extended_until->equalTo($request->received_at->copy()->addDays(90)));
        Mail::assertSent(GdprMail::class, fn (GdprMail $m) => $m->template === 'request-extended');

        // Never beyond received_at + 90 days.
        $this->actingAs($admin)->post(route('gdpr.admin.requests.action', [$request, 'extend']), ['days' => 10, 'reason' => 'More'])->assertSessionHasErrors('days');

        $this->actingAs($admin)->post(route('gdpr.admin.requests.action', [$request, 'complete']), ['response' => ''])->assertSessionHasErrors('response');
        $this->actingAs($admin)->post(route('gdpr.admin.requests.action', [$request, 'complete']), ['response' => 'Sent by e-mail'])->assertRedirect();
        $request->refresh();
        $this->assertSame('completed', $request->status);
        $this->assertNotNull($request->completed_at);
        $this->assertSame($admin->id, $request->handled_by);
        Mail::assertSent(GdprMail::class, fn (GdprMail $m) => $m->template === 'request-closed');

        $this->assertSame(['created', 'started', 'note', 'extended', 'completed'], $request->events()->orderBy('id')->pluck('event')->all());
        $this->actingAs($admin)->get(route('gdpr.admin.requests.show', $request))->assertOk()->assertSee('Checked logs');
    }

    public function test_a_failing_subject_mail_keeps_the_action_and_shows_in_the_timeline(): void
    {
        Mail::fake();
        $admin = $this->makeAdmin();
        $request = $this->received($this->makeUser(['email' => 'down@example.test']));
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('550 down@example.test'));
        Log::spy();

        $this->actingAs($admin)->post(route('gdpr.admin.requests.action', [$request, 'complete']), ['response' => 'Done'])->assertRedirect();

        $this->assertSame('completed', $request->fresh()->status);
        $this->assertSame(['created', 'completed', 'mail_failed'], $request->events()->orderBy('id')->pluck('event')->all());
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => ! str_contains(json_encode($context), 'down@example.test'));
    }

    public function test_reject_requires_response(): void
    {
        Mail::fake();
        $admin = $this->makeAdmin();
        $request = $this->received();
        $this->actingAs($admin)->post(route('gdpr.admin.requests.action', [$request, 'reject']), [])->assertSessionHasErrors('response');
        $this->actingAs($admin)->post(route('gdpr.admin.requests.action', [$request, 'reject']), ['response' => 'Manifestly unfounded'])->assertRedirect();
        $this->assertSame('rejected', $request->fresh()->status);
    }

    public function test_overdue_and_due_soon(): void
    {
        $request = $this->received();
        $this->assertFalse($request->isOverdue());
        $this->travel(31)->days();
        $this->assertTrue($request->fresh()->isOverdue());
        $this->assertSame(1, DataRequest::overdue()->count());

        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('gdpr.admin.requests.index', ['overdue' => 1]))->assertOk()->assertSee($request->uuid);
        $this->actingAs($admin)->get(route('gdpr.admin.dashboard'))->assertOk();
    }

    public function test_admin_export_and_erasure_for_subject(): void
    {
        Mail::fake();
        $admin = $this->makeAdmin();
        $user = $this->makeUser();
        $request = $this->received($user);

        $this->actingAs($admin)->get(route('gdpr.admin.requests.export', $request))->assertOk()->assertDownload();

        $this->actingAs($admin)->post(route('gdpr.admin.requests.action', [$request, 'erase']), [])->assertSessionHasErrors('confirm');
        $this->actingAs($admin)->post(route('gdpr.admin.requests.action', [$request, 'erase']), ['confirm' => '1'])->assertRedirect();
        $this->assertNull(User::find($user->id));
        $this->assertNull($request->fresh()->user_id);
        $this->assertContains('erased', $request->events()->pluck('event')->all());
    }

    public function test_unknown_action_is_404(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->post(route('gdpr.admin.requests.index').'/'.$this->received()->id.'/explode')->assertNotFound();
    }

    public function test_unverified_requests_cannot_be_exported(): void
    {
        Mail::fake();
        $admin = $this->makeAdmin();
        $user = $this->makeUser();
        [$request] = app(RequestManager::class)->createGuest(['type' => 'access', 'email' => $user->email, 'name' => 'X', 'details' => 'x']);

        $this->actingAs($admin)->get(route('gdpr.admin.requests.export', $request))->assertForbidden();
        $this->assertNotContains('exported', $request->events()->pluck('event')->all());
    }
}
