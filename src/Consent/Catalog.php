<?php

namespace BlazingSun\Gdpr\Consent;

use BlazingSun\Gdpr\Settings;

/**
 * Categories and services of the cookie banner (spec §3.1) and the granularity rules (§3.3):
 * a category counts as allowed only when every one of its services is allowed; an empty optional category never is.
 */
class Catalog
{
    public const KEY_PATTERN = '/^[a-z0-9_-]{1,40}$/';

    public const MAX_CATEGORIES = 20;

    public const MAX_SERVICES = 50;

    private const SERVICE_FIELDS = ['key' => '', 'name' => '', 'category' => '', 'provider' => '', 'purpose' => '', 'duration' => '', 'cookies' => '', 'block' => '', 'script' => ''];

    /** Consent Mode v2 signals per category (§3.6); security_storage is always granted. */
    private const CONSENT_MODE = [
        'marketing' => ['ad_storage', 'ad_user_data', 'ad_personalization'],
        'statistics' => ['analytics_storage'],
        'preferences' => ['functionality_storage', 'personalization_storage'],
    ];

    public function __construct(private readonly Settings $settings) {}

    /** @return array<string, array{key:string,label:string,description:string,services:list<array>}> */
    public function categories(): array
    {
        $categories = [];
        foreach (array_slice($this->settings->banner()['categories'], 0, self::MAX_CATEGORIES) as $category) {
            $key = (string) ($category['key'] ?? '');
            if (preg_match(self::KEY_PATTERN, $key) === 1) {
                $categories[$key] = ['key' => $key, 'label' => (string) ($category['label'] ?? $key), 'description' => (string) ($category['description'] ?? ''), 'services' => []];
            }
        }
        // "necessary" can be renamed but never removed.
        $categories = ['necessary' => $categories['necessary'] ?? ['key' => 'necessary', 'label' => 'Necessary', 'description' => '', 'services' => []]] + $categories;
        foreach ($this->services() as $service) {
            $categories[$service['category']]['services'][] = $service;
        }

        return $categories;
    }

    /** Built-in services first, then the admin's. @return array<string, array> */
    public function services(): array
    {
        $categoryKeys = array_map(fn ($category) => $category['key'] ?? '', $this->settings->banner()['categories']);
        $services = [];
        $rows = array_merge(
            array_map(fn ($row) => ['builtin' => true] + $row, config('gdpr.builtin_services', [])),
            array_slice($this->settings->banner()['services'], 0, self::MAX_SERVICES),
        );
        foreach ($rows as $row) {
            $service = array_replace(self::SERVICE_FIELDS, array_intersect_key($row, self::SERVICE_FIELDS));
            $service = array_map(fn ($value) => (string) $value, $service);
            $service['builtin'] = (bool) ($row['builtin'] ?? false);
            $service['cookies'] = str_replace('{session}', (string) config('session.cookie'), $service['cookies']);
            if (preg_match(self::KEY_PATTERN, $service['key']) !== 1 || isset($services[$service['key']])) {
                continue;
            }
            if (! in_array($service['category'], $categoryKeys, true) && $service['category'] !== 'necessary') {
                $service['category'] = $this->fallbackCategory();
            }
            $services[$service['key']] = $service;
        }

        return $services;
    }

    /** @return list<string> */
    public function necessaryServices(): array
    {
        return array_keys(array_filter($this->services(), fn ($service) => $service['category'] === 'necessary'));
    }

    /** Known keys only, necessary always included, sorted (the order the signature uses). */
    public function normalise(array $services): array
    {
        $keys = array_values(array_unique(array_merge(
            $this->necessaryServices(),
            array_intersect(array_map('strval', $services), array_keys($this->services())),
        )));
        sort($keys);

        return $keys;
    }

    /** Categories fully allowed by these services (§3.3). @return list<string> */
    public function categoriesFor(array $services): array
    {
        $allowed = [];
        foreach ($this->categories() as $key => $category) {
            $serviceKeys = array_column($category['services'], 'key');
            if ($key === 'necessary' || ($serviceKeys !== [] && array_diff($serviceKeys, $services) === [])) {
                $allowed[] = $key;
            }
        }

        return $allowed;
    }

    /** A category key needs the whole category; a service key only that service. */
    public function allows(array $services, string $key): bool
    {
        if (isset($this->categories()[$key])) {
            return in_array($key, $this->categoriesFor($services), true);
        }

        return in_array($key, $services, true) || in_array($key, $this->necessaryServices(), true);
    }

    /** Where held-back content goes when no service claims it. */
    public function fallbackCategory(): string
    {
        $keys = array_values(array_filter(
            array_map(fn ($category) => (string) ($category['key'] ?? ''), $this->settings->banner()['categories']),
            fn ($key) => $key !== 'necessary' && $key !== '',
        ));

        return in_array('third_party', $keys, true) ? 'third_party' : (end($keys) ?: 'necessary');
    }

    /** @return array<string, string> URL fragment => service key ('' for necessary services: never blocked). */
    public function blockRules(): array
    {
        $rules = [];
        foreach ($this->services() as $service) {
            foreach (preg_split('/[\s,]+/', $service['block'], -1, PREG_SPLIT_NO_EMPTY) as $fragment) {
                $rules[$fragment] = $service['category'] === 'necessary' ? '' : $service['key'];
            }
        }

        return $rules;
    }

    /** @return array<string, 'granted'|'denied'> */
    public function consentModeState(array $categories): array
    {
        $state = [];
        foreach (self::CONSENT_MODE as $category => $signals) {
            foreach ($signals as $signal) {
                $state[$signal] = in_array($category, $categories, true) ? 'granted' : 'denied';
            }
        }
        $state['security_storage'] = 'granted';

        return $state;
    }

    /** sha256 of every text the visitor saw in the banner and dialog, in the current locale (proof, §2). */
    public function bannerHash(): string
    {
        $banner = $this->settings->banner();
        $texts = [app()->getLocale(), $banner['mode'], $this->bannerText()];
        foreach ($this->categories() as $category) {
            $texts[] = [__($category['label']), __($category['description']), array_map(
                fn ($service) => [__($service['name']), __($service['purpose']), $service['cookies'], __($service['duration'])],
                $category['services'],
            )];
        }

        return hash('sha256', json_encode($texts, JSON_UNESCAPED_UNICODE));
    }

    public function bannerText(): string
    {
        $text = trim((string) $this->settings->banner()['text']);

        return $text !== '' ? $text : __('We use cookies to make this site work and, with your permission, to remember your preferences and measure how the site is used.');
    }

    /** What the browser needs: categories with their services, cookie patterns per service. */
    public function forBrowser(): array
    {
        return array_values(array_map(fn ($category) => [
            'key' => $category['key'],
            'label' => __($category['label']),
            'services' => array_map(fn ($service) => ['key' => $service['key'], 'name' => __($service['name']), 'cookies' => $service['cookies']], $category['services']),
        ], $this->categories()));
    }
}
