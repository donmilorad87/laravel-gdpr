<?php

namespace BlazingSun\Gdpr\Http\Controllers\Admin;

use BlazingSun\Gdpr\Consent\Catalog;
use BlazingSun\Gdpr\Retention\RetentionTask;
use BlazingSun\Gdpr\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Banner, compliance, contacts and retention settings (spec §6). */
class SettingsController
{
    private const SECTIONS = ['banner', 'compliance', 'contacts', 'retention'];

    public function __construct(private readonly Settings $settings) {}

    public function edit(string $section, Catalog $catalog): View
    {
        abort_unless(in_array($section, self::SECTIONS, true), 404);

        return view('gdpr::admin.settings.'.$section, [
            'section' => $section,
            'banner' => $this->settings->banner(),
            'retention' => $this->settings->retention(),
            'contacts' => $this->settings->contacts(),
            'lastRun' => $this->settings->get('retention_last_run'),
            'catalog' => $catalog,
            'builtinServices' => config('gdpr.builtin_services'),
            'canEditScripts' => Gate::allows(config('gdpr.gates.scripts', 'admin')),
        ]);
    }

    public function update(Request $request, string $section): RedirectResponse
    {
        abort_unless(in_array($section, self::SECTIONS, true), 404);
        match ($section) {
            'banner' => $this->updateBanner($request),
            'compliance' => $this->updateCompliance($request),
            'contacts' => $this->settings->save('contacts', $this->validateContacts($request)),
            'retention' => $this->settings->save('retention', $request->validate([
                // The consent proof must outlive the cookie it backs.
                'consent_months' => ['required', 'integer', 'between:1,120', 'min:'.(int) ceil($this->settings->banner()['cookie_days'] / 30)],
                'closed_request_months' => ['required', 'integer', 'between:1,240'],
                'inactive_account_months' => ['nullable', 'integer', 'between:1,240'],
                'inactive_warning_days' => ['required', 'integer', 'between:1,365'],
            ]) + ['inactive_account_months' => null]),
        };

        return redirect()->route('gdpr.admin.settings.edit', $section)->with('gdpr_status', __('Settings saved.'));
    }

    public function runRetention(RetentionTask $task): RedirectResponse
    {
        $task->run();

        return redirect()->route('gdpr.admin.settings.edit', 'retention')->with('gdpr_status', __('Retention task finished.'));
    }

    private function updateBanner(Request $request): void
    {
        // Blank rows of the form ("add a service") are not services.
        $request->merge(['services' => array_values(array_filter(
            (array) $request->input('services', []),
            fn ($row) => is_array($row) && trim((string) ($row['key'] ?? '').($row['name'] ?? '')) !== '',
        ))]);
        $categoryKeys = array_column((array) $request->input('categories', []), 'key');
        $builtinKeys = array_column(config('gdpr.builtin_services'), 'key');
        $data = $request->validate([
            'text' => ['nullable', 'string', 'max:1000'],
            'position' => ['required', Rule::in(['bottom', 'center', 'corner'])],
            'categories' => ['required', 'array', 'max:'.Catalog::MAX_CATEGORIES],
            'categories.*.key' => ['required', 'string', 'regex:'.Catalog::KEY_PATTERN, 'distinct'],
            'categories.*.label' => ['required', 'string', 'max:80'],
            'categories.*.description' => ['nullable', 'string', 'max:500'],
            'services' => ['array', 'max:'.Catalog::MAX_SERVICES],
            'services.*.key' => ['required', 'string', 'regex:'.Catalog::KEY_PATTERN, 'distinct', Rule::notIn($builtinKeys)],
            'services.*.name' => ['required', 'string', 'max:120'],
            'services.*.category' => ['required', Rule::in($categoryKeys)],
            'services.*.provider' => ['nullable', 'string', 'max:255'],
            'services.*.purpose' => ['nullable', 'string', 'max:500'],
            'services.*.duration' => ['nullable', 'string', 'max:120'],
            'services.*.cookies' => ['nullable', 'string', 'max:500', 'regex:/^[A-Za-z0-9_\-*.,\s]*$/'],
            'services.*.block' => ['nullable', 'string', 'max:1000'],
            'services.*.script' => ['nullable', 'string', 'max:20000'],
        ]);
        if (! in_array('necessary', $categoryKeys, true)) {
            array_unshift($data['categories'], ['key' => 'necessary', 'label' => 'Necessary', 'description' => '']);
        }

        // Raw HTML snippets are only for the "scripts" gate; others keep what is stored.
        $mayScript = Gate::allows(config('gdpr.gates.scripts', 'admin'));
        $storedScripts = array_column($this->settings->banner()['services'], 'script', 'key');
        if (! $mayScript) {
            $this->keepScriptsBehindConsent($data['services'] ?? [], $storedScripts);
        }
        $services = array_map(fn (array $service) => [
            'key' => $service['key'], 'name' => $service['name'], 'category' => $service['category'],
            'provider' => (string) ($service['provider'] ?? ''), 'purpose' => (string) ($service['purpose'] ?? ''),
            'duration' => (string) ($service['duration'] ?? ''), 'cookies' => (string) ($service['cookies'] ?? ''),
            'block' => (string) ($service['block'] ?? ''),
            'script' => $mayScript ? (string) ($service['script'] ?? '') : (string) ($storedScripts[$service['key']] ?? ''),
        ], $data['services'] ?? []);
        $categories = array_map(fn (array $category) => [
            'key' => $category['key'], 'label' => $category['label'], 'description' => (string) ($category['description'] ?? ''),
        ], $data['categories']);

        $this->settings->saveBanner(['text' => (string) ($data['text'] ?? ''), 'position' => $data['position'], 'categories' => $categories, 'services' => $services]);
    }

    /** Scripts of "necessary" services print without consent: only the scripts gate may move a scripted service there. */
    private function keepScriptsBehindConsent(array $services, array $storedScripts): void
    {
        $storedCategories = array_column($this->settings->banner()['services'], 'category', 'key');
        foreach ($services as $index => $service) {
            if ($service['category'] === 'necessary' && ($storedScripts[$service['key']] ?? '') !== ''
                && ($storedCategories[$service['key']] ?? null) !== 'necessary') {
                throw ValidationException::withMessages([
                    "services.$index.category" => __('Only an administrator who may edit scripts can make a service with a script necessary.'),
                ]);
            }
        }
    }

    private function updateCompliance(Request $request): void
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(['optin', 'optout'])],
            'cookie_days' => ['required', 'integer', 'between:1,395', 'max:'.$this->settings->retention()['consent_months'] * 30],
            'minimum_age' => ['required', 'integer', 'between:13,21'],
            'respect_gpc' => ['nullable', 'boolean'],
            'consent_mode' => ['nullable', 'boolean'],
            'block_external' => ['nullable', 'boolean'],
            'reconsent' => ['nullable', 'boolean'],
        ]);
        $this->settings->save('banner', [
            'mode' => $data['mode'], 'cookie_days' => (int) $data['cookie_days'],
            'respect_gpc' => $request->boolean('respect_gpc'), 'consent_mode' => $request->boolean('consent_mode'),
            'block_external' => $request->boolean('block_external'),
        ]);
        $this->settings->save('retention', ['minimum_age' => (int) $data['minimum_age']]);
        if ($request->boolean('reconsent')) {
            $this->settings->bumpConsentVersion();
        }
    }

    private function validateContacts(Request $request): array
    {
        $data = $request->validate([
            'controller_name' => ['nullable', 'string', 'max:255'],
            'controller_address' => ['nullable', 'string', 'max:500'],
            'controller_email' => ['nullable', 'email:filter', 'max:255'],
            'controller_phone' => ['nullable', 'string', 'max:64'],
            'dpo_name' => ['nullable', 'string', 'max:255'],
            'dpo_email' => ['nullable', 'email:filter', 'max:255'],
            'dpo_phone' => ['nullable', 'string', 'max:64'],
            'authority_name' => ['nullable', 'string', 'max:255'],
            'authority_url' => ['nullable', 'url:https,http', 'max:500'],
            'notification_emails' => ['nullable', 'string', 'max:1000', function (string $attribute, mixed $value, \Closure $fail) {
                foreach (preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $email) {
                    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                        $fail(__('":email" is not a valid e-mail address.', ['email' => $email]));
                    }
                }
            }],
        ]);

        return array_map(fn ($value) => (string) $value, $data + array_fill_keys(array_keys(config('gdpr.defaults.contacts')), ''));
    }
}
