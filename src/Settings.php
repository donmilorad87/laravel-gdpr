<?php

namespace BlazingSun\Gdpr;

use Illuminate\Support\Facades\DB;

/**
 * Admin-editable settings (spec §2), one JSON row per group in gdpr_settings, merged over config('gdpr.defaults').
 * Groups: banner, retention, contacts, retention_last_run.
 */
class Settings
{
    /** @var array<string, array<string, mixed>|null> */
    private array $cache = [];

    public function get(string $key): ?array
    {
        if (! array_key_exists($key, $this->cache)) {
            $raw = DB::table($this->table())->where('key', $key)->value('value');
            $this->cache[$key] = is_string($raw) ? json_decode($raw, true) : null;
        }

        return $this->cache[$key];
    }

    /** Merges $values into the stored group. */
    public function save(string $key, array $values): void
    {
        $merged = array_replace($this->get($key) ?? [], $values);
        DB::table($this->table())->updateOrInsert(['key' => $key], ['value' => json_encode($merged, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        $this->cache[$key] = $merged;
    }

    public function banner(): array
    {
        $banner = array_replace(config('gdpr.defaults.banner'), $this->get('banner') ?? []);
        foreach (['respect_gpc', 'consent_mode', 'block_external'] as $flag) {
            $banner[$flag] = (bool) $banner[$flag];
        }
        $banner['cookie_days'] = max(1, min(395, (int) $banner['cookie_days']));
        $banner['consent_version'] = max(1, (int) $banner['consent_version']);
        $banner['mode'] = $banner['mode'] === 'optout' ? 'optout' : 'optin';
        $banner['position'] = in_array($banner['position'], ['bottom', 'center', 'corner'], true) ? $banner['position'] : 'bottom';

        return $banner;
    }

    /** Saves banner settings; a change to categories or services asks every visitor again (spec §3.5). */
    public function saveBanner(array $values): void
    {
        $current = $this->banner();
        $changed = (array_key_exists('categories', $values) && $values['categories'] !== $current['categories'])
            || (array_key_exists('services', $values) && $values['services'] !== $current['services']);
        if ($changed) {
            $values['consent_version'] = $current['consent_version'] + 1;
        }
        $this->save('banner', $values);
    }

    public function bumpConsentVersion(): int
    {
        $version = $this->banner()['consent_version'] + 1;
        $this->save('banner', ['consent_version' => $version]);

        return $version;
    }

    public function retention(): array
    {
        $retention = array_replace(config('gdpr.defaults.retention'), $this->get('retention') ?? []);
        foreach (['consent_months', 'closed_request_months', 'inactive_warning_days', 'minimum_age'] as $int) {
            $retention[$int] = (int) $retention[$int];
        }
        $retention['inactive_account_months'] = $retention['inactive_account_months'] === null || $retention['inactive_account_months'] === ''
            ? null : (int) $retention['inactive_account_months'];

        return $retention;
    }

    public function contacts(): array
    {
        return array_replace(config('gdpr.defaults.contacts'), $this->get('contacts') ?? []);
    }

    /** Admin addresses for new requests, digests and breaches; falls back to the controller's address. */
    public function notificationEmails(): array
    {
        $contacts = $this->contacts();
        $emails = preg_split('/[\s,;]+/', (string) $contacts['notification_emails'], -1, PREG_SPLIT_NO_EMPTY);
        if ($emails === []) {
            $emails = array_filter([$contacts['dpo_email'], $contacts['controller_email']]);
        }

        return array_values(array_unique(array_filter($emails, fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))));
    }

    private function table(): string
    {
        return config('gdpr.table_prefix', 'gdpr_').'settings';
    }
}
