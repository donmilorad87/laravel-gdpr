# GDPR module — functional specification (v1)

One specification, three independent implementations with **identical behaviour and design**:

| Codebase | Where | Stack |
|---|---|---|
| Laravel package | `~/Desktop/gdpr` (this repo), used by geogalleries | Laravel 13, Blade, vanilla ES6 classes |
| WordPress theme | `~/Desktop/ctwptest/wp-content/themes/blazing-sun/includes/Gdpr` | WP, PHP 8.5, TypeScript |
| blazing_sun | `~/Desktop/blazing_sun/server` + `src` | vanilla PHP 8.5 + Twig + MySQL, ES6 classes |

No code is shared. A change to this spec is implemented in all three. The **visual design** of the banner/dialog is the
WordPress theme's (`assets/frontend/vite/src/scss/_cookie-consent.scss`), ported to each codebase. Baseline = the WP
theme's GDPR module (cookie banner, script blocking, Consent Mode v2, consent log, export, erasure) plus the gaps below.

Legal references: GDPR Art. 5(1)(e) storage limitation, 6 legal bases, 7 proof/withdrawal of consent, 8 children,
12 transparency & deadlines, 13–14 information, 15 access, 16 rectification, 17 erasure, 18 restriction, 20 portability,
21 objection, 25 privacy by default, 30 records of processing, 33–34 breach notification, 37–39 DPO; ePrivacy Art. 5(3).

---

## 1. Principles

- **Privacy by default (Art. 25):** module enabled by default, mode `optin`, only *necessary* services on until the
  visitor chooses. Nothing non-essential loads before consent.
- **Proof over convenience (Art. 7(1)):** every consent decision is stored server-side with enough context to prove it.
- **Withdrawal as easy as giving (Art. 7(3)):** a persistent re-open button on every page; one click to reject all.
- **No dark patterns:** "Reject all" and "Accept all" are equally prominent; no pre-ticked optional toggles.
- **Minimise:** IPs stored anonymised (IPv4 last octet zeroed, IPv6 last 80 bits zeroed); user agent truncated to 255.

## 2. Data model

Table names are prefixed per platform (`gdpr_` in Laravel/blazing_sun, `{wp_prefix}bs_gdpr_` in WP).

**consents** — one row per decision (Art. 7 proof)
`id, consent_id (uuid, issued by the server), user_id (nullable), action (accept_all|reject_all|save|withdraw|gpc),
services (json: allowed service keys), categories (json: categories fully allowed — see §3.3), consent_version (int),
policy_version (int|null), banner_hash (sha256 of the banner + dialog text shown), locale, page (path only, no query),
ip (anonymised), user_agent, created_at`. Indexes: consent_id, user_id, created_at.

**requests** — data-subject requests (Art. 12, 15–22)
`id, uuid, type (access|portability|rectification|erasure|restriction|objection|other), status
(unverified|received|in_progress|extended|completed|rejected), user_id (nullable), email, name, details,
verify_token_hash, verified_at, received_at, due_at (= received_at + 30 days), extended_until (≤ received_at + 90 days,
Art. 12(3)), extension_reason, completed_at, response, handled_by, created_at, updated_at`.
**request_events** — audit trail: `id, request_id, actor (user id or "subject"/"system"), event, note, created_at`.

**processing_activities** — Art. 30 register
`id, name, purpose, legal_basis (consent|contract|legal_obligation|vital_interests|public_task|legitimate_interests),
legitimate_interest (text, when that basis), data_subjects, data_categories, special_categories (bool + note),
recipients, third_country_transfers (+ safeguards), retention, security_measures, role (controller|processor),
created_at, updated_at`. Seeded with the site's own activities (accounts, galleries/content, contact, consent log,
server logs, emails).

**breaches** — Art. 33/34 log
`id, uuid, title, detected_at, occurred_at, description, data_categories, subjects_count (approx),
records_count (approx), consequences, measures, risk (none|low|risk|high), authority_deadline (= detected_at + 72 h),
authority_notified_at, authority_reference, delay_reason (required if notified after the deadline),
subjects_notified_at (required when risk = high, Art. 34), status (open|contained|closed), created_by, timestamps`.

**policies** — versioned documents
`id, document (privacy|terms|cookies), version (int, per document), title, summary_of_changes, url or body,
published_at, requires_reconsent (bool)`.

**acceptances** — terms/privacy acceptance at registration and after re-consent
`id, user_id, document, version, accepted_at, ip (anonymised), user_agent`.

**settings** (key/value or one JSON option)
- controller: name, address, email, phone; dpo: name, email, phone (Art. 37–39); supervisory authority name + URL
- banner: text, position (bottom|center|corner), cookie_days (default 180, 1–395), mode (optin|optout),
  respect_gpc (true), consent_mode (true), block_external (true), consent_version (int), categories[], services[]
- retention: consent_months (24), closed_request_months (36), inactive_account_months (null = off),
  inactive_warning_days (30); minimum_age (16)
- notifications: admin email(s) for new requests, overdue reminders, breaches

**User profile fields** (platform-specific, exported and erased like all personal data): full_name, phone, address,
info (free text, e.g. for prize delivery), marketing_opt_in (+ timestamp).

## 3. Cookie consent

### 3.1 Categories and services
Five default categories: `necessary` (always on, switch disabled), `preferences`, `statistics`, `marketing`,
`third_party`. Admin can add/rename/remove (max 20). Each category holds **services** (max 50): `key, name, category,
provider, purpose, duration, cookies (names, `prefix*` wildcards), block (URL fragments), script (HTML snippet,
admin-only)`. Built-in services: the consent cookie, session/login, theme, language.

### 3.2 Banner and dialog (WP theme design)
Banner: text + link to privacy policy, buttons **Options / Reject all / Accept all** (equal weight). In `optout`
mode "Reject all" reads "Do not sell or share my personal information". Dialog (`<dialog>`, `showModal`): one switch
per category (`role="switch"`) with a "?" panel listing its services, each with its own switch; Save choices,
Reject all, Accept all. After the first choice a floating cookie button re-opens the dialog; any
`[data-gdpr-consent-open]` element does too. Escape closes the dialog and returns focus.

### 3.3 Granularity (fixes the WP bug)
A **category** counts as allowed only when **all** its services are allowed. Scripts tagged with a category key need
the whole category; scripts tagged with a service key need only that service. Consent Mode mapping uses categories.

### 3.4 Storage and the server-issued id
1. On a choice the browser POSTs `{action, services[], consent_version, banner_hash, page}` to the consent endpoint.
2. The server validates keys, creates the uuid, logs the row, returns `{consent_id, signature, issued_at}` where
   `signature = HMAC-SHA256(app secret, uuid|consent_version|issued_at|sorted services)` (first 32 hex chars).
   If the POST fails, a refusal still applies to the page; a grant does not (the banner stays open with an error).
3. The browser writes cookie `gdpr_consent = v{consent_version}~{uuid}~{unix}~{key.key…}~{signature}`,
   `path=/; SameSite=Lax; Secure` (on https), `max-age = cookie_days`.
4. The server trusts the cookie only when the signature verifies, the version is current and `{unix}` is at most
   `cookie_days` old (retention `consent_months × 30` must be ≥ `cookie_days`); otherwise the banner
   shows again. Endpoint: public (pages are cached), CSRF-exempt, rate limit 10/min per IP (IPv6: per /64), body ≤ 4 KB.

### 3.5 Re-consent
`consent_version` bumps automatically when categories/services change or a policy with `requires_reconsent` is
published, and manually ("Ask every visitor again"). Logged-in users whose last acceptance of the current
privacy/terms version is missing see a blocking re-acceptance notice after login.

### 3.6 Laws and signals
`optin` (default): nothing optional until allowed. `optout`: allowed until refused; Global Privacy Control
(`navigator.globalPrivacyControl`) is treated as refusal and logged as action `gpc`.
Google Consent Mode v2: inline `default` (denied unless allowed) printed first in `<head>`; `update` on each change.
Mapping: marketing → ad_storage, ad_user_data, ad_personalization; statistics → analytics_storage;
preferences → functionality_storage, personalization_storage; security_storage always granted.

### 3.7 Blocking
Server-side, on the final HTML (DOM-based, not regex): external `<script src>`, `<iframe>`, `<img>` tracking pixels
(≤ 2×2 px or URL matching a service), `<link rel=stylesheet|preconnect>` and font URLs matching a service's `block`
fragments, and (when block_external) any other-origin script/iframe → `type="text/plain"` / `data-gdpr-src` +
`data-gdpr-consent="<key>"`. Inline scripts are blocked when tagged `type="text/plain" data-gdpr-consent`. Admin
snippets are printed inside `<template data-gdpr-consent>`. The browser activates allowed elements and renders a
placeholder with an "Allow <service>" button on blocked iframes.

### 3.8 Withdrawal
Revoking a service deletes its cookies (name or `prefix*`) on the current host **and every parent domain**
(try each suffix; the browser ignores invalid ones — fixes the `co.uk` bug), logs action `withdraw`, reloads.

### 3.9 Public JS API
`window.gdprConsent.open()`, `.has(key)`, `.services()`, event `gdpr:consent` (`detail: {services, categories}`).

### 3.10 Cookie declaration
Shortcode / partial / Twig function `gdpr_cookie_declaration` renders a table per category (name, provider, purpose,
cookies, duration) and a "Change your cookie choices" button.

## 4. User GDPR zone (logged-in, "Privacy" area of the profile)

1. **My data** — every group the exporters return, rendered as text (never HTML).
2. **Profile details** — full name, phone, address, info, marketing opt-in: edit directly (Art. 16).
3. **Download my data** (Art. 15/20) — JSON `{schema: "gdpr-export/1", exported_at, subject:{id,email},
   groups:[{key,label,items:[{field:value}]}]}` plus a human-readable HTML file, as a ZIP.
4. **Consents** — current cookie choices (button to change), consent history, policy acceptances with versions.
5. **Requests** — submit restriction / objection / rectification (fields that can't be self-edited) / other;
   list own requests with status and due date. Erasure and export are self-service (no request needed).
6. **Delete my account** (Art. 17) — current password + confirmation checkbox, rate limit 5 / 15 min; refused for
   administrators. Runs every registered eraser, logs out, sends a confirmation email.

## 5. Guest requests

Public page "Privacy request": type, email, name, details, privacy notice. Saves `unverified`, emails a verification
link (token, 48 h, stored hashed). On click → `received`, `received_at` set, `due_at = +30 days`, admin notified,
subject gets a receipt with the reference and due date. Rate limit 3 / hour per IP and per email. Unverified
requests are deleted after 7 days.

## 6. Admin GDPR zone (capability: admin only)

- **Dashboard** — open requests, overdue (past due/extended date), due in 7 days; breaches inside the 72-hour window;
  last retention run; settings warnings (no privacy policy, no DPO/controller contact, mode).
- **Requests** — list (filter by status/type/overdue), detail with timeline; actions: start, add note, extend (reason
  required, max +60 days, subject emailed), export data for the subject (runs exporters by user/email, download ZIP),
  run erasure (confirm), complete / reject (response text required, subject emailed).
- **Consent log** — search by consent id, user, email, date; detail shows the stored proof; CSV export (UTF-8,
  formula-injection safe: values starting with = + - @ tab CR are prefixed with `'`).
- **Cookie banner** — categories, services (scripts only for super-admins), texts, position, preview.
- **Compliance** — mode, GPC, Consent Mode, block external, cookie days, ask everyone again, minimum age.
- **Policies** — versions per document; publish new version (optionally requires re-consent).
- **Processing register** (Art. 30) — CRUD + CSV export.
- **Breaches** (Art. 33/34) — CRUD; 72-hour countdown; risk; authority/subject notification dates; delay reason when
  late; "notify subjects" email template (manual send, subject list by user id/email).
- **Contacts** — controller, DPO, supervisory authority, notification emails.
- **Retention** — the settings of §2 + "run now" + last run summary.

## 7. Scheduled tasks (daily)

1. Delete consent rows older than `consent_months`; for erased users, consent rows are **anonymised**
   (user_id = null, ip = null) instead of deleted, so proof survives without identifying the person.
2. Delete closed requests (+ events) older than `closed_request_months`.
3. Delete unverified guest requests older than 7 days.
4. Inactive accounts (if enabled): warn by email `inactive_warning_days` before, then erase.
5. Email the admin a digest of overdue requests and of breaches whose 72-hour deadline is < 24 h away.
Laravel: scheduler command `gdpr:retention`. blazing_sun: `server/bin/gdpr-retention.php` via cron.
WP: WP-Cron daily event (+ run on admin dashboard load if WP-Cron is disabled).

## 8. Registration

Required server-side-validated checkboxes: "I accept the Terms (vN) and Privacy Policy (vN)" and "I am at least
{minimum_age}". Both stored in **acceptances**. Optional, unticked marketing opt-in stored with timestamp.

## 9. Emails (all translatable)

Request verification (guest), request received (subject), new request (admin/DPO), request extended, request completed
/ rejected (subject), overdue digest (admin), account deleted (subject), inactive-account warning, breach notification
to subjects (template, manual).

## 10. Security

Admin capability on every admin route, CSRF on every state change (except the public consent endpoint), rate limits as
above, signed consent ids, output escaping everywhere, exports rendered with textContent, CSV injection prefix,
no personal data in application logs, tokens stored hashed, verification links single-use.

## 11. i18n and accessibility

Every string translatable (EN source; SR, FR, ES at least in geogalleries). WCAG 2.2 AA: focus trap via `<dialog>`,
labelled switches, visible focus, 4.5:1 contrast, no colour-only status.

## 12. Tests (each codebase)

Consent endpoint (validation, signature, rate limit, granularity), cookie verification, blocking transform, exporters,
erasers (anonymised consent proof), request lifecycle and deadlines, guest verification, breach deadlines,
retention task, registration acceptances, admin authorisation, CSV injection, E2E: banner accept/reject/withdraw,
profile export/delete, guest request, admin request handling.
