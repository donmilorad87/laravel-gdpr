<?php

namespace BlazingSun\Gdpr\Tests\Feature;

use BlazingSun\Gdpr\Mail\GdprMail;
use BlazingSun\Gdpr\Models\Breach;
use BlazingSun\Gdpr\Tests\TestCase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class BreachTest extends TestCase
{
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'title' => 'Lost laptop', 'detected_at' => '2026-12-01 10:00', 'occurred_at' => '2026-11-30 22:00',
            'description' => 'Unencrypted laptop', 'risk' => 'low', 'status' => 'open',
        ];
    }

    public function test_deadline_is_72_hours_after_detection(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->post(route('gdpr.admin.breaches.store'), $this->payload())->assertRedirect();
        $breach = Breach::sole();
        $this->assertSame('2026-12-04 10:00:00', $breach->authority_deadline->format('Y-m-d H:i:s'));
        $this->assertSame($admin->id, $breach->created_by);
        $this->assertNotEmpty($breach->uuid);
    }

    public function test_late_notification_requires_delay_reason(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->post(route('gdpr.admin.breaches.store'), $this->payload(['authority_notified_at' => '2026-12-05 10:00']))
            ->assertSessionHasErrors('delay_reason');
        $this->actingAs($admin)->post(route('gdpr.admin.breaches.store'), $this->payload(['authority_notified_at' => '2026-12-03 10:00']))
            ->assertSessionHasNoErrors();
    }

    public function test_high_risk_cannot_be_closed_without_notifying_subjects(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->post(route('gdpr.admin.breaches.store'), $this->payload(['risk' => 'high', 'status' => 'closed']))
            ->assertSessionHasErrors('subjects_notified_at');
        $this->actingAs($admin)->post(route('gdpr.admin.breaches.store'), $this->payload(['risk' => 'high', 'status' => 'closed', 'subjects_notified_at' => '2026-12-02 10:00']))
            ->assertSessionHasNoErrors();
    }

    public function test_within_window_and_hours_left(): void
    {
        $breach = Breach::create($this->payload(['detected_at' => now()->subHours(10)]));
        $this->assertTrue($breach->insideWindow());
        $this->assertSame(62, $breach->hoursLeft());
        $this->travel(70)->hours();
        $this->assertFalse($breach->fresh()->insideWindow());
    }

    public function test_notify_subjects_sends_template_to_list(): void
    {
        Mail::fake();
        $admin = $this->makeAdmin();
        $user = $this->makeUser();
        $breach = Breach::create($this->payload(['risk' => 'high']));

        $this->actingAs($admin)->post(route('gdpr.admin.breaches.notify', $breach), [
            'recipients' => $user->id."\nother@example.test\nnot valid",
            'subject' => 'About your data', 'body' => 'We lost a laptop.',
        ])->assertRedirect();

        Mail::assertSent(GdprMail::class, 2);
        Mail::assertSent(GdprMail::class, fn (GdprMail $m) => $m->template === 'breach-notification' && $m->hasTo($user->email));
        $this->assertNotNull($breach->fresh()->subjects_notified_at);
    }

    public function test_one_failing_recipient_does_not_stop_the_others(): void
    {
        $admin = $this->makeAdmin();
        $breach = Breach::create($this->payload(['risk' => 'high']));
        $pending = \Mockery::mock();
        $pending->shouldReceive('send')->once();
        Mail::shouldReceive('to')->with('broken@example.test')->andThrow(new \RuntimeException('550 broken@example.test'));
        Mail::shouldReceive('to')->with('fine@example.test')->andReturn($pending);
        Log::spy();

        $this->actingAs($admin)->post(route('gdpr.admin.breaches.notify', $breach), [
            'recipients' => "broken@example.test\nfine@example.test", 'subject' => 'About your data', 'body' => 'We lost a laptop.',
        ])->assertRedirect()->assertSessionHas('gdpr_status', fn ($status) => str_contains($status, '1 person notified') && str_contains($status, '1 could not be reached'));

        $this->assertNotNull($breach->fresh()->subjects_notified_at);
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => ! str_contains(json_encode($context), 'broken@example.test'));
    }

    public function test_pages_render(): void
    {
        $admin = $this->makeAdmin();
        $breach = Breach::create($this->payload());
        $this->actingAs($admin)->get(route('gdpr.admin.breaches.index'))->assertOk()->assertSee('Lost laptop');
        $this->actingAs($admin)->get(route('gdpr.admin.breaches.create'))->assertOk();
        $this->actingAs($admin)->get(route('gdpr.admin.breaches.edit', $breach))->assertOk();
        $this->actingAs($admin)->put(route('gdpr.admin.breaches.update', $breach), $this->payload(['title' => 'Stolen laptop']))->assertRedirect();
        $this->assertSame('Stolen laptop', $breach->fresh()->title);
        $this->actingAs($admin)->delete(route('gdpr.admin.breaches.destroy', $breach))->assertRedirect();
        $this->assertSame(0, Breach::count());
    }
}
