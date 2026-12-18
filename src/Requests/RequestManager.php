<?php

namespace BlazingSun\Gdpr\Requests;

use BlazingSun\Gdpr\GdprManager;
use BlazingSun\Gdpr\Mail\GdprMail;
use BlazingSun\Gdpr\Models\DataRequest;
use BlazingSun\Gdpr\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/** Lifecycle and deadlines of data-subject requests (Art. 12(3): 30 days, extendable to 90 in total). */
class RequestManager
{
    public function __construct(private readonly Settings $settings, private readonly GdprManager $gdpr) {}

    /** Guest request: stored unverified; the e-mailed token (stored hashed) confirms the address. @return array{0: DataRequest, 1: string} */
    public function createGuest(array $data): array
    {
        $token = Str::random(48);
        $request = DataRequest::create([
            'uuid' => (string) Str::uuid(), 'type' => $data['type'], 'status' => 'unverified',
            'email' => $data['email'], 'name' => $data['name'] ?? null, 'details' => $data['details'] ?? null,
            'verify_token_hash' => hash('sha256', $token),
        ]);
        $this->log($request, 'subject', 'created');
        Mail::to($request->email)->send(new GdprMail('request-verification', __('Confirm your privacy request'), [
            'token' => $token, 'url' => route('gdpr.request.verify', $token), 'hours' => (int) config('gdpr.deadlines.verification_hours', 48),
            'type' => $request->type,
        ]));

        return [$request, $token];
    }

    /** Single-use, expiring verification. Null when the token is unknown, used or expired. */
    public function verify(string $token): ?DataRequest
    {
        $hash = hash('sha256', $token);
        $request = DataRequest::where('verify_token_hash', $hash)
            ->where('status', 'unverified')
            ->where('created_at', '>=', now()->subHours((int) config('gdpr.deadlines.verification_hours', 48)))
            ->first();
        if ($request === null) {
            return null;
        }
        $values = ['verify_token_hash' => null, 'verified_at' => now()] + $this->receivedValues();
        // Conditional update: of two concurrent clicks only one changes the row and sends the e-mails.
        $claimed = DataRequest::whereKey($request->getKey())->where('status', 'unverified')->where('verify_token_hash', $hash)->update($values);
        if ($claimed !== 1) {
            return null;
        }
        $request->forceFill($values)->syncOriginal();
        $this->log($request, 'subject', 'verified');
        $this->notifyReceived($request);

        return $request;
    }

    /** A signed-in user's request: the account already proves the address. */
    public function createForUser(Model $user, string $type, ?string $details): DataRequest
    {
        $request = new DataRequest([
            'uuid' => (string) Str::uuid(), 'type' => $type, 'user_id' => $user->getKey(),
            'email' => $user->getAttribute('email'), 'name' => $user->getAttribute('full_name') ?: $user->getAttribute('username') ?: $user->getAttribute('name'),
            'details' => $details, 'verified_at' => now(),
        ]);
        $this->receive($request, 'subject');

        return $request;
    }

    public function start(DataRequest $request, Model $admin): void
    {
        $this->transition($request, $admin, 'in_progress', 'started');
    }

    public function note(DataRequest $request, Model $admin, string $note): void
    {
        $this->log($request, (string) $admin->getKey(), 'note', $note);
    }

    /** Max +60 days per extension and never past received_at + 90 days; the subject is told why. */
    public function extend(DataRequest $request, Model $admin, int $days, string $reason): void
    {
        $until = $this->maxExtension($request, $days);
        $request->forceFill(['extended_until' => $until, 'extension_reason' => $reason, 'status' => 'extended', 'handled_by' => $admin->getKey()])->save();
        $this->log($request, (string) $admin->getKey(), 'extended', $reason);
        $this->mailSubject($request, 'request-extended', __('Your privacy request needs more time'), ['until' => $until->toDateString(), 'reason' => $reason]);
    }

    /** Latest date an extension of $days may reach, or an exception when it is not allowed. */
    public function maxExtension(DataRequest $request, int $days): Carbon
    {
        $limit = $request->received_at->copy()->addDays((int) config('gdpr.deadlines.response_days', 30) + (int) config('gdpr.deadlines.max_extension_days', 60));
        $until = $request->deadline()->copy()->addDays($days);
        if ($days < 1 || $days > (int) config('gdpr.deadlines.max_extension_days', 60) || $until->greaterThan($limit)) {
            throw new InvalidArgumentException('Extension beyond the Art. 12(3) limit.');
        }

        return $until;
    }

    public function close(DataRequest $request, Model $admin, string $status, string $response): void
    {
        $request->forceFill(['response' => $response, 'completed_at' => now(), 'handled_by' => $admin->getKey()]);
        $this->transition($request, $admin, $status, $status, $response);
        $this->mailSubject($request, 'request-closed', $status === 'completed' ? __('Your privacy request is complete') : __('Your privacy request was declined'), [
            'status' => $status, 'response' => $response,
        ]);
    }

    /** Runs every eraser for the subject's account; administrators are never erased this way. */
    public function erase(DataRequest $request, Model $admin): bool
    {
        $user = $this->subjectAccount($request);
        if ($user === null || $this->gdpr->isAdmin($user)) {
            return false;
        }
        $this->gdpr->erase($user);
        $this->log($request->refresh(), (string) $admin->getKey(), 'erased');

        return true;
    }

    public function subjectAccount(DataRequest $request): ?Model
    {
        $model = config('gdpr.user_model');

        return $request->user_id ? $model::find($request->user_id) : $model::where('email', $request->email)->first();
    }

    private function receive(DataRequest $request, string $actor): void
    {
        $request->forceFill($this->receivedValues());
        DB::transaction(function () use ($request, $actor) {
            $request->save();
            $this->log($request, $actor, 'created');
        });
        $this->notifyReceived($request);
    }

    private function receivedValues(): array
    {
        $now = now();

        return ['status' => 'received', 'received_at' => $now, 'due_at' => $now->copy()->addDays((int) config('gdpr.deadlines.response_days', 30))];
    }

    private function notifyReceived(DataRequest $request): void
    {
        $data = ['reference' => $request->uuid, 'type' => $request->type, 'due' => $request->due_at->toDateString()];
        $this->mailSubject($request, 'request-received', __('We received your privacy request'), $data);
        $admins = $this->settings->notificationEmails();
        if ($admins !== []) {
            $this->send($request, $admins, new GdprMail('request-new', __('New privacy request'), $data + [
                'url' => route('gdpr.admin.requests.show', $request), 'email' => $request->email,
            ]));
        }
    }

    private function transition(DataRequest $request, Model $admin, string $status, string $event, ?string $note = null): void
    {
        $request->forceFill(['status' => $status, 'handled_by' => $admin->getKey()])->save();
        $this->log($request, (string) $admin->getKey(), $event, $note);
    }

    private function mailSubject(DataRequest $request, string $template, string $subject, array $data): void
    {
        $this->send($request, $request->email, new GdprMail($template, $subject, $data + ['reference' => $request->uuid, 'type' => $request->type]));
    }

    /** A failed e-mail never undoes the step already saved: logged without the address (§10) and shown in the timeline. */
    private function send(DataRequest $request, string|array $to, GdprMail $mail): void
    {
        try {
            Mail::to($to)->send($mail);
        } catch (Throwable $e) {
            Log::error('GDPR: a request e-mail could not be sent.', ['request' => $request->uuid, 'template' => $mail->template, 'error' => $e::class]);
            $this->log($request, 'system', 'mail_failed', $mail->template);
        }
    }

    public function log(DataRequest $request, string $actor, string $event, ?string $note = null): void
    {
        $request->events()->create(['actor' => $actor, 'event' => $event, 'note' => $note]);
    }
}
