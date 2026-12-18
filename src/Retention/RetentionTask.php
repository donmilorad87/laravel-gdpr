<?php

namespace BlazingSun\Gdpr\Retention;

use BlazingSun\Gdpr\GdprManager;
use BlazingSun\Gdpr\Mail\GdprMail;
use BlazingSun\Gdpr\Models\Breach;
use BlazingSun\Gdpr\Models\Consent;
use BlazingSun\Gdpr\Models\DataRequest;
use BlazingSun\Gdpr\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Daily storage-limitation task (spec §7, Art. 5(1)(e)). */
class RetentionTask
{
    /** Accounts handled per run, so one run stays short; the rest go the next day. */
    protected const ACCOUNT_BATCH = 500;

    /** Rows per DELETE, and at most this many DELETEs per table and run: no long lock on tables the site writes to. */
    private const DELETE_BATCH = 1000;

    private const MAX_DELETE_BATCHES = 500;

    public function __construct(private readonly Settings $settings, private readonly GdprManager $gdpr) {}

    public function run(): array
    {
        $retention = $this->settings->retention();
        $summary = [
            'consents_deleted' => $this->deleteInBatches(Consent::where('created_at', '<', now()->subMonths($retention['consent_months']))),
            'requests_deleted' => $this->deleteInBatches(DataRequest::whereIn('status', ['completed', 'rejected'])
                ->where('completed_at', '<', now()->subMonths($retention['closed_request_months']))),
            'unverified_deleted' => $this->deleteInBatches(DataRequest::where('status', 'unverified')
                ->where('created_at', '<', now()->subDays((int) config('gdpr.deadlines.unverified_days', 7)))),
            'inactive_warned' => 0,
            'inactive_erased' => 0,
        ];
        if ($retention['inactive_account_months'] !== null && $retention['inactive_account_months'] > 0) {
            [$summary['inactive_warned'], $summary['inactive_erased']] = $this->inactiveAccounts($retention['inactive_account_months'], $retention['inactive_warning_days']);
        }
        [$summary['overdue_requests'], $summary['urgent_breaches']] = $this->digest();
        $this->settings->save('retention_last_run', ['at' => now()->toIso8601String(), 'summary' => $summary]);

        return $summary;
    }

    /** @return array{0:int, 1:int} warned, erased */
    private function inactiveAccounts(int $months, int $warningDays): array
    {
        $model = config('gdpr.user_model');
        $lastSeen = 'COALESCE(gdpr_last_seen_at, created_at)';
        $cutoff = now()->subMonths($months);

        $warned = 0;
        $handled = 0;
        // Administrators are skipped, not marked: walk past them so they never use up a run's batch.
        $toWarn = $model::whereNull('gdpr_inactive_warned_at')->whereRaw("$lastSeen < ?", [$cutoff->copy()->addDays($warningDays)])->lazyById(100);
        foreach ($toWarn as $user) {
            if ($handled >= static::ACCOUNT_BATCH) {
                break;
            }
            if ($this->gdpr->isAdmin($user)) {
                continue;
            }
            $handled++;
            try {
                Mail::to($user->email)->send(new GdprMail('inactive-warning', __('Your account will be deleted'), [
                    'days' => $warningDays, 'url' => url('/'),
                ]));
            } catch (Throwable) {
                // Not marked as warned, so the next run retries; the mailer's message would carry the address.
                Log::error('GDPR retention: inactive-account warning could not be sent.', ['user_id' => $user->getKey()]);

                continue;
            }
            $user->forceFill(['gdpr_inactive_warned_at' => now()])->save();
            $warned++;
        }

        $erased = 0;
        $handled = 0;
        $toErase = $model::where('gdpr_inactive_warned_at', '<=', now()->subDays($warningDays))->whereRaw("$lastSeen < ?", [$cutoff])->lazyById(100);
        foreach ($toErase as $user) {
            if ($handled >= static::ACCOUNT_BATCH) {
                break;
            }
            if ($this->gdpr->isAdmin($user)) {
                continue;
            }
            $handled++;
            try {
                $this->gdpr->erase($user);
                $erased++;
            } catch (Throwable $e) {
                // No personal data in logs (§10): the id is enough to find the account; SQL errors carry their bindings.
                Log::error('GDPR retention: erasing inactive account failed.', ['user_id' => $user->getKey(), 'error' => $e instanceof QueryException ? $e::class : $e->getMessage()]);
            }
        }

        return [$warned, $erased];
    }

    /** Deletes the rows matching $query in id batches; whatever is left goes on the next run. */
    private function deleteInBatches(Builder $query): int
    {
        $deleted = 0;
        for ($batch = 0; $batch < self::MAX_DELETE_BATCHES; $batch++) {
            $ids = (clone $query)->limit(self::DELETE_BATCH)->pluck('id');
            if ($ids->isEmpty()) {
                break;
            }
            $deleted += $query->getModel()->newQuery()->whereKey($ids)->delete();
        }

        return $deleted;
    }

    /** @return array{0:int, 1:int} overdue requests, breaches whose 72-hour deadline is < 24 h away */
    private function digest(): array
    {
        $overdue = DataRequest::overdue()->orderBy('due_at')->limit(200)->get(['uuid', 'type', 'email', 'due_at', 'extended_until']);
        $breaches = Breach::awaitingAuthority()->whereBetween('authority_deadline', [now(), now()->addDay()])->limit(200)->get(['uuid', 'title', 'authority_deadline']);
        $admins = $this->settings->notificationEmails();
        if (($overdue->isNotEmpty() || $breaches->isNotEmpty()) && $admins !== []) {
            Mail::to($admins)->send(new GdprMail('overdue-digest', __('GDPR: overdue requests and breach deadlines'), [
                'requests' => $overdue->map(fn ($r) => ['reference' => $r->uuid, 'type' => $r->type, 'due' => $r->deadline()->toDateString()])->all(),
                'breaches' => $breaches->map(fn ($b) => ['reference' => $b->uuid, 'title' => $b->title, 'deadline' => $b->authority_deadline->toDateTimeString()])->all(),
                'url' => route('gdpr.admin.dashboard'),
            ]));
        }

        return [$overdue->count(), $breaches->count()];
    }
}
