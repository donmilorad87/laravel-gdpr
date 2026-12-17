<?php

namespace BlazingSun\Gdpr\Http\Controllers\Admin;

use BlazingSun\Gdpr\Models\Breach;
use BlazingSun\Gdpr\Models\DataRequest;
use BlazingSun\Gdpr\Models\Policy;
use BlazingSun\Gdpr\Settings;
use Illuminate\View\View;

class DashboardController
{
    public function __invoke(Settings $settings): View
    {
        $contacts = $settings->contacts();
        $warnings = array_filter([
            Policy::current('privacy') === null ? __('No privacy policy is published.') : null,
            $contacts['controller_email'] === '' ? __('The controller\'s contact details are missing.') : null,
            $contacts['dpo_email'] === '' ? __('No data protection officer contact is set (needed if you must appoint one, Art. 37).') : null,
            $settings->banner()['mode'] === 'optout' ? __('The banner is in opt-out mode: in the EU, optional cookies need prior opt-in consent.') : null,
            $settings->notificationEmails() === [] ? __('No notification e-mail is set: new requests and deadlines are not e-mailed to anyone.') : null,
        ]);

        return view('gdpr::admin.dashboard', [
            'open' => DataRequest::open()->count(),
            'overdue' => DataRequest::overdue()->count(),
            'dueSoon' => DataRequest::dueWithin(7)->count(),
            'breaches' => Breach::awaitingAuthority()->where('authority_deadline', '>', now())->orderBy('authority_deadline')->get(),
            'lastRun' => $settings->get('retention_last_run'),
            'warnings' => $warnings,
            'mode' => $settings->banner()['mode'],
        ]);
    }
}
