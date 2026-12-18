# Changelog

All notable changes to laravel-gdpr (`blazingsun/laravel-gdpr`). Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
versions: [SemVer](https://semver.org/). Newest first.

## [Unreleased]

## [1.0.2] - 2026-12-18
### Fixed
- The `gdpr:retention` task runs in-process from the scheduler, so it also runs on hosts that disable `proc_open` (it never ran there before).

## [1.0.1] - 2026-12-18
### Security
- Only an admin who may manage scripts can mark a scripted service as necessary, so no one else can make a script run before consent.
### Fixed
- A failing e-mail no longer stops a breach notice half-way or turns a saved privacy-request step into an error; the failure is logged without the address and shows in the request timeline.
- Retention deletes in batches by id, and skipped admin accounts no longer use up the account batch.
### Changed
- Coding standard: `.editorconfig`, ESLint and Stylelint (BEM) next to Pint, run by `npm run lint`.
- CI runs Pint, PHPUnit on MariaDB and the JS tests on every push, pull request and tag.

## [1.0.0] - 2026-12-17
### Added
- First release: GDPR compliance for Laravel 13 apps.
- Consent banner that blocks each service's scripts until consent, with Google Consent Mode v2.
- Signed consent log and versioned policies that ask for consent again after a change.
- Privacy zone for users: data export, account erasure and privacy requests.
- Admin GDPR area with the Art. 30 register, breach log and request handling.
- Retention task and a DataSource bridge for each host app's personal data.

[Unreleased]: https://github.com/donmilorad87/laravel-gdpr/compare/v1.0.2...HEAD
[1.0.2]: https://github.com/donmilorad87/laravel-gdpr/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/donmilorad87/laravel-gdpr/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/donmilorad87/laravel-gdpr/releases/tag/v1.0.0
