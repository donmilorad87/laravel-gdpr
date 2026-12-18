<?php

namespace BlazingSun\Gdpr\Http\Controllers\Admin;

use BlazingSun\Gdpr\Mail\GdprMail;
use BlazingSun\Gdpr\Models\Breach;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\View\View;
use Throwable;

/** Art. 33/34 breach log with the 72-hour countdown and the manual subject notification. */
class BreachController
{
    private const MAX_RECIPIENTS = 1000;

    public function index(): View
    {
        return view('gdpr::admin.breaches.index', ['items' => Breach::latest('detected_at')->paginate(25)]);
    }

    public function create(): View
    {
        return view('gdpr::admin.breaches.form', ['item' => new Breach(['detected_at' => now(), 'risk' => 'low', 'status' => 'open'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $breach = Breach::create($this->validated($request) + ['created_by' => $request->user()->getAuthIdentifier()]);

        return redirect()->route('gdpr.admin.breaches.edit', $breach)->with('gdpr_status', __('Saved.'));
    }

    public function edit(Breach $breach): View
    {
        return view('gdpr::admin.breaches.form', ['item' => $breach]);
    }

    public function update(Request $request, Breach $breach): RedirectResponse
    {
        $breach->update($this->validated($request));

        return redirect()->route('gdpr.admin.breaches.edit', $breach)->with('gdpr_status', __('Saved.'));
    }

    public function destroy(Breach $breach): RedirectResponse
    {
        $breach->delete();

        return redirect()->route('gdpr.admin.breaches.index')->with('gdpr_status', __('Deleted.'));
    }

    /** Art. 34: e-mails the admin-written notice to a list of user ids / e-mail addresses. */
    public function notify(Request $request, Breach $breach): RedirectResponse
    {
        $data = $request->validate([
            'recipients' => ['required', 'string', 'max:100000'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:20000'],
        ]);
        $sent = 0;
        $failed = 0;
        foreach ($this->resolveRecipients($data['recipients']) as $email) {
            try {
                Mail::to($email)->send(new GdprMail('breach-notification', $data['subject'], ['body' => $data['body'], 'reference' => $breach->uuid]));
                $sent++;
            } catch (Throwable $e) {
                // One bad address must not stop the others; the mailer's message would carry the address (§10).
                Log::error('GDPR: a breach notification could not be sent.', ['breach' => $breach->uuid, 'error' => $e::class]);
                $failed++;
            }
        }
        if ($sent > 0) {
            $breach->forceFill(['subjects_notified_at' => $breach->subjects_notified_at ?? now()])->save();
        }
        $status = trans_choice(':count person notified.|:count people notified.', $sent)
            .($failed > 0 ? ' '.__(':count could not be reached; see the log.', ['count' => $failed]) : '');

        return redirect()->route('gdpr.admin.breaches.edit', $breach)->with('gdpr_status', $status);
    }

    /** One user id or e-mail per line; anything else is skipped. @return list<string> */
    private function resolveRecipients(string $list): array
    {
        $lines = array_slice(preg_split('/[\r\n,;]+/', $list, -1, PREG_SPLIT_NO_EMPTY), 0, self::MAX_RECIPIENTS);
        $lines = array_map('trim', $lines);
        $ids = array_filter($lines, 'ctype_digit');
        $model = config('gdpr.user_model');
        $emails = $ids === [] ? [] : $model::whereIn((new $model)->getKeyName(), $ids)->pluck('email')->all();
        foreach ($lines as $line) {
            if (filter_var($line, FILTER_VALIDATE_EMAIL) !== false) {
                $emails[] = $line;
            }
        }

        return array_values(array_unique(array_map('strtolower', $emails)));
    }

    private function validated(Request $request): array
    {
        $text = ['nullable', 'string', 'max:10000'];
        $validator = validator($request->all(), [
            'title' => ['required', 'string', 'max:255'],
            'detected_at' => ['required', 'date'],
            'occurred_at' => ['nullable', 'date'],
            'description' => $text, 'data_categories' => $text, 'consequences' => $text, 'measures' => $text,
            'subjects_count' => ['nullable', 'integer', 'min:0'],
            'records_count' => ['nullable', 'integer', 'min:0'],
            'risk' => ['required', Rule::in(Breach::RISKS)],
            'authority_notified_at' => ['nullable', 'date'],
            'authority_reference' => ['nullable', 'string', 'max:255'],
            'delay_reason' => $text,
            'subjects_notified_at' => ['nullable', 'date'],
            'status' => ['required', Rule::in(Breach::STATUSES)],
        ]);
        $validator->after(function (Validator $validator) use ($request) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $deadline = Carbon::parse($request->input('detected_at'))->addHours((int) config('gdpr.deadlines.breach_hours', 72));
            if ($request->filled('authority_notified_at') && Carbon::parse($request->input('authority_notified_at'))->greaterThan($deadline) && ! $request->filled('delay_reason')) {
                $validator->errors()->add('delay_reason', __('Explain the delay: the authority was notified after the 72-hour deadline (Art. 33(1)).'));
            }
            // Art. 34: a high-risk breach cannot be closed before the people affected are told.
            if ($request->input('risk') === 'high' && $request->input('status') === 'closed' && ! $request->filled('subjects_notified_at')) {
                $validator->errors()->add('subjects_notified_at', __('A high-risk breach needs the date the people affected were notified (Art. 34).'));
            }
        });

        return $validator->validate();
    }
}
