# blazingsun/laravel-gdpr

GDPR toolkit for Laravel 13 (PHP 8.5): cookie consent with server-signed proof, server-side script blocking, Google
Consent Mode v2, a user privacy area (view / edit / download / delete), guest data-subject requests, an admin area
(requests, consent log, banner, compliance, policies, Art. 30 register, breaches, contacts, retention) and a daily
retention task. Behaviour follows [`SPEC.md`](SPEC.md). No runtime dependencies besides `illuminate/*`, `ext-dom` and
`ext-zip`; the front end is vanilla ES6 classes and SCSS you build with your own Vite.

## Install

```jsonc
// host composer.json
"repositories": [{ "type": "path", "url": "../gdpr", "options": { "symlink": true } }],
"require": { "blazingsun/laravel-gdpr": "*" }
```

```bash
composer update blazingsun/laravel-gdpr
php artisan vendor:publish --tag=gdpr-config        # config/gdpr.php (optional)
php artisan vendor:publish --tag=gdpr-migrations    # optional: migrations also run from the package
php artisan vendor:publish --tag=gdpr-lang          # optional: lang/vendor/gdpr/*.json (en, sr, fr, es)
php artisan vendor:publish --tag=gdpr-views         # optional: resources/views/vendor/gdpr
php artisan migrate
```

The service provider and the `Gdpr` facade are auto-discovered. If the app runs in Docker, mount the package directory
too (the path repository is a symlink).

## Layout placement

```blade
<head>
    <x-gdpr::consent-mode />          {{-- optional: Consent Mode default first in <head>; the banner prints it otherwise --}}
    @vite([...])
</head>
<body>
    …
    <x-gdpr::banner />               {{-- banner + options dialog + floating button + re-consent notice; once, end of <body> --}}
</body>
```

Pages extend `config('gdpr.layout.view')` (default `layouts.app`) and fill `@section(config('gdpr.layout.section'))`
(default `content`) and `title`.

Other components and directives:

| Blade | Purpose |
|---|---|
| `<x-gdpr::cookie-declaration />` | Cookie policy table per category + "Change your cookie choices" (§3.10) |
| `<x-gdpr::registration-consents />` | Terms/privacy (with versions), minimum age, optional marketing checkboxes (§8) |
| `@gdprAllowed('statistics') … @endgdprAllowed` | Server-side check of the signed consent cookie |
| any element with `data-gdpr-consent-open` | Re-opens the cookie dialog |
| `<script type="text/plain" data-gdpr-consent="statistics">…</script>` | Inline script run only after consent |

## Registration (host controller)

```php
use BlazingSun\Gdpr\Facades\Gdpr;

$request->validate([...$yourRules, ...Gdpr::registrationRules()]);   // gdpr_terms, gdpr_age required; gdpr_marketing optional
$user = User::create(...);
Gdpr::recordRegistration($user, $request);                          // acceptances (terms, privacy, age) + marketing opt-in
```

## Data sources: the bridge to each app's own data

Every app holds different personal data. Describe it with one class per kind of data and list them in
`config/gdpr.php` (`php artisan vendor:publish --tag=gdpr-config`); the package exports and erases them with its own:

```php
// config/gdpr.php
'sources' => [App\Gdpr\GalleriesSource::class, App\Gdpr\VotesSource::class],
'account_deleter' => null,                       // or a Contracts\AccountDeleter class (anonymise instead of delete)
'profile' => ['hidden' => ['api_token', 'google_refresh_token']],   // never exported, on top of $hidden

// app/Gdpr/GalleriesSource.php
class GalleriesSource implements \BlazingSun\Gdpr\Contracts\DataSource
{
    public function key(): string { return 'galleries'; }
    public function label(): string { return 'Galleries'; }
    public function export(Model $user): iterable { return $user->galleries()->get(['title', 'created_at']); }
    public function erase(Model $user): void { $user->galleries()->get()->each->delete(); }
}
```

- A source keyed `profile` replaces the built-in profile group (for user tables full of tokens and provider ids).
- `erase()` runs inside the erasure transaction (see below); outside services go in `DB::afterCommit()`.
- `account_deleter` is the last step, after every source: by default `$user->delete()` (soft deletes respected);
  apps that must keep the row (bookings, invoices) anonymise it there instead.
- `Gdpr::source($instanceOrClass)` registers one at runtime.

## Exporters and erasers

Closures work too, in a service provider's `boot()`:

```php
Gdpr::exporter('galleries', fn (User $user) => $user->galleries()->get(['title', 'created_at'])->toArray(), 'Galleries');
Gdpr::eraser('galleries', function (User $user) {
    $user->galleries()->each->delete();          // files, rows…
});
```

Exporters return a list of rows (`array`s or models). Built in: `profile` (the user's attributes minus `$hidden`,
including the profile columns), `consents`, `acceptances`, `requests`. `Gdpr::erase($user)` runs every host eraser,
anonymises the user's consent rows (`user_id`, `ip` → null; proof kept), deletes acceptances, unlinks requests and
deletes the user, in one transaction.

Erasers run inside that database transaction: delete files (or call other non-transactional services) only after it
commits, so a failure later in the erasure cannot leave rows pointing at files that are already gone:

```php
Gdpr::eraser('galleries', function (User $user) {
    $paths = $user->galleries()->pluck('cover_path')->all();
    $user->galleries()->delete();
    DB::afterCommit(fn () => Storage::disk('public')->delete($paths));
});
```

Other API: `Gdpr::export($user, ?$email)`, `Gdpr::exportZip($user, ?$email)` (path of a temp ZIP),
`Gdpr::needsReconsent($user)`, `Gdpr::recordAcceptance($user, $request, ['terms', 'privacy'])`, `Gdpr::isAdmin($user)`,
`Gdpr::consent()->has('statistics')`.

## Scheduler

`gdpr:retention` is registered on the scheduler (`daily()`) by the package; the host only needs the usual cron:
`* * * * * php artisan schedule:run`. It deletes old consents, closed requests and unverified requests, warns then
erases inactive accounts (when enabled; never administrators), and e-mails the admin digest. Run it from the admin
Retention page too.

## Vite (JS and SCSS)

```js
// resources/js/app.js
import '../../vendor/blazingsun/laravel-gdpr/resources/js/gdpr.js';         // banner, privacy area, confirmations
// admin pages (or always, it is small):
import '../../vendor/blazingsun/laravel-gdpr/resources/js/gdpr-admin.js';   // row editor, breach countdown
```

```scss
// resources/scss/app.scss
@use '../../vendor/blazingsun/laravel-gdpr/resources/scss/gdpr';
@use '../../vendor/blazingsun/laravel-gdpr/resources/scss/gdpr-admin';

// Recolour from the host theme (all optional; defaults meet WCAG AA):
:root {
    --gdpr-bg: var(--color-panel-solid);
    --gdpr-fg: var(--color-text);
    --gdpr-muted: var(--color-text-muted);
    --gdpr-line: var(--color-border);
    --gdpr-accent: #2f6b4f;
    --gdpr-accent-fg: #fff;
    --gdpr-focus: #ffbf47;
}
```

Tokens: `--gdpr-bg, --gdpr-fg, --gdpr-muted, --gdpr-line, --gdpr-accent, --gdpr-accent-fg, --gdpr-danger,
--gdpr-danger-fg, --gdpr-success, --gdpr-warning-bg, --gdpr-warning-fg, --gdpr-focus, --gdpr-switch-off, --gdpr-radius, --gdpr-z`.
With a symlinked path repository, `vite dev` may need `server.fs.allow: ['..']` (or the real package path).

Browser API: `window.gdprConsent.open()`, `.has(key)`, `.services()`; event `gdpr:consent` on `document`
(`detail: {services, categories}`).

## Routes

| Name | Method + path (defaults) | Middleware |
|---|---|---|
| `gdpr.consent` | POST `gdpr/consent` | web, throttle 10/min/IP, **no CSRF** |
| `gdpr.policy.show` | GET `legal/{privacy\|terms\|cookies}` | web |
| `gdpr.request.create` / `.store` / `.verify` | GET/POST `privacy-request`, GET `privacy-request/verify/{token}` | web; store 3/h per IP and per e-mail |
| `gdpr.privacy.index` | GET `privacy` | web, auth |
| `gdpr.privacy.profile` | PUT `privacy/profile` | |
| `gdpr.privacy.export` | GET `privacy/export` (ZIP) | 6/min |
| `gdpr.privacy.requests.store` | POST `privacy/requests` | |
| `gdpr.privacy.reconsent` | POST `privacy/reconsent` | |
| `gdpr.privacy.destroy` | DELETE `privacy/account` | 5 / 15 min |
| `gdpr.admin.dashboard` | GET `adminportal/gdpr` | web, auth, verified, can:admin |
| `gdpr.admin.requests.index` / `.show` / `.export` / `.action` | `requests`, `requests/{id}`, `requests/{id}/export`, POST `requests/{id}/{start\|note\|extend\|complete\|reject\|erase}` | |
| `gdpr.admin.consents.index` / `.show` / `.export` | `consents`, `consents/{id}`, `consents/export` (CSV) | |
| `gdpr.admin.settings.edit` / `.update` | GET/PUT `settings/{banner\|compliance\|contacts\|retention}` | |
| `gdpr.admin.retention.run` | POST `retention/run` | |
| `gdpr.admin.policies.index` / `.store` | GET/POST `policies` | |
| `gdpr.admin.processing.*` | resource `processing` (no show) + GET `processing/export` (CSV) | |
| `gdpr.admin.breaches.*` | resource `breaches` (no show) + POST `breaches/{id}/notify` | |

Prefixes and middleware: `config('gdpr.routes.*')`. The HTML blocking middleware is appended to the `web` group
(`gdpr.register_middleware`); turn that off to place `BlazingSun\Gdpr\Http\Middleware\BlockScripts` yourself.

Behind a reverse proxy or load balancer, configure Laravel's trusted proxies (`->withMiddleware(fn ($m) =>
$m->trustProxies(at: [...]))` in `bootstrap/app.php`). Otherwise every visitor has the proxy's IP: the rate limits
(per IP, IPv6 per /64) then throttle everyone together, consent proof stores the proxy's address, and the blocker
may see the upstream host instead of the public one.

## Configuration highlights (`config/gdpr.php`)

`enabled`, `table_prefix` (`gdpr_`), `user_model`, `gates.admin` / `gates.scripts` (who may save raw service
snippets), `routes.*`, `register_middleware`, `layout.view|section|title_section`, `rate_limits.*`, `cookie_name`,
`allowed_hosts` (extra hosts treated as your own when blocking; the Vite dev server is allowed automatically),
`blocking.fail_open` (default `false`: if the HTML blocker throws, a string-level fallback still holds back every
other-origin `<script src>` / `<iframe src>`; `true` serves the page unchanged instead — env `GDPR_BLOCKING_FAIL_OPEN`),
`defaults.banner|retention|contacts` (privacy by default: enabled, `optin`, GPC respected, Consent Mode, block
external), `builtin_services`, `mail.from_address|from_name`, `deadlines.*`.

## Tests

```bash
docker run -d --name gdpr-test-mariadb -p 127.0.0.1:33061:3306 -e MARIADB_ROOT_PASSWORD=secret -e MARIADB_DATABASE=gdpr_test --tmpfs /var/lib/mysql mariadb:11.8
composer test          # PHPUnit + Testbench (DB_* env vars override phpunit.xml.dist)
composer test:js       # node --test: cookie format, granularity, cookie-deletion domains
composer lint          # Pint
npm ci && npm run lint # ESLint + Stylelint + Pint, as CI runs it
```

## Compliance checklist

| GDPR / ePrivacy | Feature |
|---|---|
| Art. 5(1)(c) minimisation | IPs anonymised (IPv4 /24, IPv6 /48), UA truncated, page path without query |
| Art. 5(1)(e) storage limitation | `gdpr:retention`: consents (24 m), closed requests (36 m), unverified (7 d), inactive accounts |
| Art. 6 legal bases | Processing register records the basis (+ legitimate interest text) |
| Art. 7(1) proof of consent | Consent log: server-issued id, HMAC signature, services, categories, versions, banner text hash |
| Art. 7(3) withdrawal | Floating button on every page, one-click Reject all, revoked cookies deleted on every parent domain |
| Art. 8 children | Minimum-age checkbox at registration (configurable, default 16) |
| Art. 12(3) deadlines | Requests due in 30 days, extension ≤ +60 (≤ 90 total) with reason e-mailed, overdue digest |
| Art. 13–14 information | Banner + cookie declaration + versioned policies with public pages |
| Art. 15 / 20 access, portability | Privacy area "My data" + ZIP (JSON `gdpr-export/1` + HTML); admin export per request |
| Art. 16 rectification | Profile details editable; rectification requests |
| Art. 17 erasure | Self-service account deletion (password + confirmation) and admin erasure; registered erasers |
| Art. 18 / 21 restriction, objection | Request types handled through the request lifecycle |
| Art. 25 privacy by default | Enabled, opt-in, only necessary services until a choice, external content held back server-side |
| Art. 30 records | Processing register (seeded) with CSV export |
| Art. 33 / 34 breaches | Breach log, 72-hour deadline + countdown, delay reason, high-risk subject notification e-mails |
| Art. 37–39 DPO | Controller, DPO, supervisory authority contacts; dashboard warnings |
| ePrivacy Art. 5(3) | Nothing optional before consent: DOM-based blocking of scripts, iframes, pixels, styles/fonts |
| CCPA / CPRA (optional) | Opt-out mode with "Do not sell or share" wording; Global Privacy Control logged as `gpc` |
