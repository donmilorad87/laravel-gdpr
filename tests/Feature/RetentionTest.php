<?php

namespace BlazingSun\Gdpr\Tests\Feature;

use BlazingSun\Gdpr\Facades\Gdpr;
use BlazingSun\Gdpr\GdprManager;
use BlazingSun\Gdpr\Mail\GdprMail;
use BlazingSun\Gdpr\Models\Breach;
use BlazingSun\Gdpr\Models\Consent;
use BlazingSun\Gdpr\Models\DataRequest;
use BlazingSun\Gdpr\Requests\RequestManager;
use BlazingSun\Gdpr\Retention\RetentionTask;
use BlazingSun\Gdpr\Settings;
use BlazingSun\Gdpr\Tests\Fixtures\User;
use BlazingSun\Gdpr\Tests\TestCase;
use Illuminate\Auth\Events\Login;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class RetentionTest extends TestCase
{
    private function consentAt($date): Consent
    {
        $consent = new Consent([
            'consent_id' => (string) Str::uuid(), 'action' => 'accept_all', 'services' => ['consent'], 'categories' => ['necessary'], 'consent_version' => 1,
        ]);
        $consent->created_at = $date;
        $consent->save();

        return $consent;
    }

    public function test_deletes_old_consents_closed_and_unverified_requests(): void
    {
        Mail::fake();
        $old = $this->consentAt(now()->subMonths(25));
        $recent = $this->consentAt(now()->subMonths(23));
        $manager = app(RequestManager::class);

        $closed = $manager->createForUser($this->makeUser(), 'access', 'x');
        $closed->forceFill(['status' => 'completed', 'completed_at' => now()->subMonths(37)])->save();
        $closedRecent = $manager->createForUser($this->makeUser(), 'access', 'x');
        $closedRecent->forceFill(['status' => 'completed', 'completed_at' => now()->subMonths(2)])->save();
        [$unverified] = $manager->createGuest(['type' => 'access', 'email' => 'g@example.test', 'name' => 'G', 'details' => 'x']);
        $unverified->forceFill(['created_at' => now()->subDays(8)])->save();

        $summary = app(RetentionTask::class)->run();

        $this->assertNull(Consent::find($old->id));
        $this->assertNotNull(Consent::find($recent->id));
        $this->assertNull(DataRequest::find($closed->id));
        $this->assertNotNull(DataRequest::find($closedRecent->id));
        $this->assertNull(DataRequest::find($unverified->id));
        $this->assertSame(1, $summary['consents_deleted']);
        $this->assertSame(1, $summary['requests_deleted']);
        $this->assertSame(1, $summary['unverified_deleted']);
        $this->assertSame($summary, app(Settings::class)->get('retention_last_run')['summary']);
    }

    public function test_inactive_accounts_are_warned_then_erased(): void
    {
        Mail::fake();
        app(Settings::class)->save('retention', ['inactive_account_months' => 12, 'inactive_warning_days' => 30]);
        $idle = $this->makeUser();
        $idle->forceFill(['gdpr_last_seen_at' => now()->subMonths(12)->addDays(10)])->save();
        $active = $this->makeUser();
        $active->forceFill(['gdpr_last_seen_at' => now()->subDay()])->save();
        $admin = $this->makeAdmin();
        $admin->forceFill(['gdpr_last_seen_at' => now()->subYears(3)])->save();

        $task = app(RetentionTask::class);
        $summary = $task->run();
        $this->assertSame(1, $summary['inactive_warned']);
        Mail::assertSent(GdprMail::class, fn (GdprMail $m) => $m->template === 'inactive-warning' && $m->hasTo($idle->email));
        $this->assertNotNull($idle->fresh()->gdpr_inactive_warned_at);

        // Second run on the same day does not warn again nor erase.
        $this->assertSame(0, $task->run()['inactive_warned']);
        $this->assertNotNull(User::find($idle->id));

        $this->travel(31)->days();
        $this->assertSame(1, $task->run()['inactive_erased']);
        $this->assertNull(User::find($idle->id));
        $this->assertNotNull(User::find($active->id));
        $this->assertNotNull(User::find($admin->id), 'administrators are never erased automatically');
    }

    public function test_skipped_administrators_do_not_use_up_the_batch(): void
    {
        Mail::fake();
        app(Settings::class)->save('retention', ['inactive_account_months' => 12, 'inactive_warning_days' => 30]);
        $admin = $this->makeAdmin();
        $idle = $this->makeUser();
        foreach ([$admin, $idle] as $user) {
            $user->forceFill(['gdpr_last_seen_at' => now()->subYears(2)])->save();
        }
        $task = new class(app(Settings::class), app(GdprManager::class)) extends RetentionTask
        {
            protected const ACCOUNT_BATCH = 1;
        };

        $this->assertSame(1, $task->run()['inactive_warned']);
        $this->assertNotNull($idle->fresh()->gdpr_inactive_warned_at);
    }

    public function test_login_resets_the_inactivity_clock(): void
    {
        $user = $this->makeUser();
        $user->forceFill(['gdpr_inactive_warned_at' => now()])->save();
        event(new Login('web', $user, false));
        $user->refresh();
        $this->assertNull($user->gdpr_inactive_warned_at);
        $this->assertNotNull($user->gdpr_last_seen_at);
    }

    public function test_digest_lists_overdue_requests_and_breaches_near_deadline(): void
    {
        Mail::fake();
        app(Settings::class)->save('contacts', ['notification_emails' => 'dpo@example.test, boss@example.test']);
        app(RequestManager::class)->createForUser($this->makeUser(), 'access', 'x');
        Breach::create(['title' => 'Leak', 'detected_at' => now()->subHours(60), 'risk' => 'risk', 'status' => 'open']);
        $this->travel(31)->days();
        Breach::create(['title' => 'Fresh leak', 'detected_at' => now()->subHours(50), 'risk' => 'risk', 'status' => 'open']);

        $summary = app(RetentionTask::class)->run();

        $this->assertSame(1, $summary['overdue_requests']);
        $this->assertSame(1, $summary['urgent_breaches']);
        Mail::assertSent(GdprMail::class, fn (GdprMail $m) => $m->template === 'overdue-digest' && $m->hasTo('dpo@example.test') && $m->hasTo('boss@example.test'));
    }

    public function test_command_runs_and_is_scheduled_daily(): void
    {
        $this->artisan('gdpr:retention')->assertSuccessful();
        $events = collect(app(Schedule::class)->events())->filter(fn ($e) => $e->description === 'gdpr:retention');
        $this->assertCount(1, $events);
        $this->assertSame('0 0 * * *', $events->first()->expression);
        // In-process: shared hosts (Hostinger) disable proc_open, so a command event never runs there.
        $this->assertInstanceOf(CallbackEvent::class, $events->first());
    }

    public function test_admin_can_run_now(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->post(route('gdpr.admin.retention.run'))->assertRedirect();
        $this->assertNotNull(app(Settings::class)->get('retention_last_run'));
        $this->actingAs($admin)->get(route('gdpr.admin.settings.edit', 'retention'))->assertOk();
    }

    public function test_one_failing_warning_mail_does_not_stop_the_run(): void
    {
        app(Settings::class)->save('retention', ['inactive_account_months' => 12, 'inactive_warning_days' => 30]);
        $broken = $this->makeUser(['email' => 'broken@example.test']);
        $fine = $this->makeUser(['email' => 'fine@example.test']);
        foreach ([$broken, $fine] as $user) {
            $user->forceFill(['gdpr_last_seen_at' => now()->subYears(2)])->save();
        }
        $pending = \Mockery::mock();
        $pending->shouldReceive('send')->once();
        Mail::shouldReceive('to')->with('broken@example.test')->andThrow(new \RuntimeException('550 broken@example.test'));
        Mail::shouldReceive('to')->with('fine@example.test')->andReturn($pending);
        Log::spy();

        $summary = app(RetentionTask::class)->run();

        $this->assertSame(1, $summary['inactive_warned']);
        $this->assertNull($broken->fresh()->gdpr_inactive_warned_at, 'warned again on the next run');
        $this->assertNotNull($fine->fresh()->gdpr_inactive_warned_at);
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => $context === ['user_id' => $broken->id]);
    }

    public function test_failed_erasure_logs_no_query_bindings(): void
    {
        Mail::fake();
        app(Settings::class)->save('retention', ['inactive_account_months' => 12, 'inactive_warning_days' => 30]);
        $user = $this->makeUser(['email' => 'idle@example.test']);
        $user->forceFill(['gdpr_last_seen_at' => now()->subYears(2), 'gdpr_inactive_warned_at' => now()->subDays(31)])->save();
        Gdpr::eraser('boom', fn ($u) => throw new QueryException('mysql', 'delete from x where email = ?', [$u->email], new \Exception('fail')));
        Log::spy();

        $this->assertSame(0, app(RetentionTask::class)->run()['inactive_erased']);
        $this->assertNotNull(User::find($user->id));
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => ($context['user_id'] ?? null) === $user->id
            && ! str_contains(json_encode($context), 'idle@example.test') && $context['error'] === QueryException::class);
    }
}
