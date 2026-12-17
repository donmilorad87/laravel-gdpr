<?php

// GDPR package configuration. Values marked "default" seed the settings an admin can change in the GDPR area;
// once saved there, the database value wins. Everything else is read only from this file.
return [

    // Art. 25 privacy by default: the module is on unless the host switches it off.
    'enabled' => env('GDPR_ENABLED', true),

    'table_prefix' => 'gdpr_',

    'user_model' => env('GDPR_USER_MODEL', 'App\\Models\\User'),

    // The bridge to this app's own personal data: classes implementing BlazingSun\Gdpr\Contracts\DataSource
    // (export group + eraser each). Gdpr::exporter()/eraser() closures still work alongside them.
    'sources' => [],

    // Class implementing Contracts\AccountDeleter for the last erase step; null = $user->delete().
    'account_deleter' => null,

    // Profile export: user columns never exported, on top of the model's $hidden (tokens, provider ids...).
    'profile' => [
        'hidden' => [],
    ],

    // Gate names (defined by the host). "admin" guards the admin area and is refused self-service account deletion;
    // "scripts" may edit the raw HTML snippets of services (super-admins).
    'gates' => [
        'admin' => 'admin',
        'scripts' => 'admin',
    ],

    'routes' => [
        'enabled' => true,
        'user_prefix' => 'privacy',
        'user_middleware' => ['web', 'auth'],
        'guest_prefix' => 'privacy-request',
        'guest_middleware' => ['web'],
        'policy_prefix' => 'legal',
        'admin_prefix' => 'adminportal/gdpr',
        'admin_middleware' => ['web', 'auth', 'verified', 'can:admin'],
        // Public, CSRF-exempt (pages may be cached), throttled.
        'consent_path' => 'gdpr/consent',
    ],

    // Adds the HTML blocking middleware to the "web" group. Set false to add BlazingSun\Gdpr\Http\Middleware\BlockScripts yourself.
    'register_middleware' => true,

    'layout' => [
        'view' => 'layouts.app',
        'section' => 'content',
        'title_section' => 'title',
    ],

    // Per minute unless stated: [attempts, decay minutes].
    'rate_limits' => [
        'consent' => [10, 1],
        'guest_request' => [3, 60],
        'delete_account' => [5, 15],
    ],

    'cookie_name' => 'gdpr_consent',

    'blocking' => [
        // When the HTML blocker throws, other-origin <script src>/<iframe src> are held back by a string-level fallback.
        // true serves the page unchanged instead (trackers may then load before consent).
        'fail_open' => env('GDPR_BLOCKING_FAIL_OPEN', false),
    ],

    // Other hosts treated as the site's own when blocking (CDN, Vite dev server is added automatically while hot).
    'allowed_hosts' => [],

    // Defaults of the settings stored in gdpr_settings (spec §2).
    'defaults' => [
        'banner' => [
            'text' => '',
            'position' => 'bottom',
            'cookie_days' => 180,
            'mode' => 'optin',
            'respect_gpc' => true,
            'consent_mode' => true,
            'block_external' => true,
            'consent_version' => 1,
            'categories' => [
                ['key' => 'necessary', 'label' => 'Necessary', 'description' => 'Needed for the site to work: signing in, security and remembering your cookie choices. They cannot be switched off.'],
                ['key' => 'preferences', 'label' => 'Preferences', 'description' => 'Remember choices such as your language or the light / dark theme between visits.'],
                ['key' => 'statistics', 'label' => 'Statistics', 'description' => 'Help us understand how the site is used, so we can improve it.'],
                ['key' => 'marketing', 'label' => 'Marketing', 'description' => 'Used to show you relevant advertising and to measure advertising campaigns.'],
                ['key' => 'third_party', 'label' => 'Third-party content', 'description' => 'Content and tools loaded from other companies, which may set their own cookies.'],
            ],
            // Services added by the admin; the built-in ones below are always present.
            'services' => [],
        ],
        'retention' => [
            'consent_months' => 24,
            'closed_request_months' => 36,
            'inactive_account_months' => null,
            'inactive_warning_days' => 30,
            'minimum_age' => 16,
        ],
        'contacts' => [
            'controller_name' => '', 'controller_address' => '', 'controller_email' => '', 'controller_phone' => '',
            'dpo_name' => '', 'dpo_email' => '', 'dpo_phone' => '',
            'authority_name' => '', 'authority_url' => '',
            'notification_emails' => '',
        ],
    ],

    // Services every site has. Cookie names follow the host's session config.
    'builtin_services' => [
        ['key' => 'consent', 'name' => 'Cookie consent', 'category' => 'necessary', 'provider' => 'This site', 'purpose' => 'Remembers your cookie choices and proves them.', 'duration' => 'Up to 180 days', 'cookies' => 'gdpr_consent', 'block' => ''],
        ['key' => 'session', 'name' => 'Sign-in session', 'category' => 'necessary', 'provider' => 'This site', 'purpose' => 'Keeps you signed in and protects forms against forgery.', 'duration' => 'Session', 'cookies' => '{session},XSRF-TOKEN,remember_web_*', 'block' => ''],
        ['key' => 'theme', 'name' => 'Light / dark theme', 'category' => 'preferences', 'provider' => 'This site', 'purpose' => 'Remembers the theme you picked.', 'duration' => '1 year', 'cookies' => 'theme', 'block' => ''],
        ['key' => 'language', 'name' => 'Language', 'category' => 'preferences', 'provider' => 'This site', 'purpose' => 'Remembers your language.', 'duration' => '1 year', 'cookies' => 'locale', 'block' => ''],
    ],

    // Null = the application's mail.from.
    'mail' => [
        'from_address' => env('GDPR_MAIL_FROM_ADDRESS'),
        'from_name' => env('GDPR_MAIL_FROM_NAME'),
    ],

    // Days a data-subject request may take (Art. 12(3)): answer within 30, extend by at most 60 more.
    'deadlines' => [
        'response_days' => 30,
        'max_extension_days' => 60,
        'verification_hours' => 48,
        'unverified_days' => 7,
        'breach_hours' => 72,
    ],
];
