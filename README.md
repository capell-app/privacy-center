# Privacy Centre

<!-- prettier-ignore-start -->

## What It Does

Privacy Centre adds consent policies and records, policy acceptances, privacy requests, subject export and erasure, and configurable retention rules.

- **Price and availability:** Check current availability and price on the [Capell Marketplace listing](https://capell.app/extensions/privacy-center).
- **Licence:** Check the licence terms on the [Capell Marketplace listing](https://capell.app/extensions/privacy-center).
- **Requires:** `PHP ^8.4`, `capell-app/admin ^1.0.66`, `capell-app/core ^1.0.75`, `capell-app/frontend ^1.0.72`, `filament/filament ^5.7.6`, `filament/support ^5.7.6`, `laravel/framework ^12.61.1|^13.12.0`, `lorisleiva/laravel-actions ^2.8`, `spatie/laravel-data ^4.5`, `spatie/laravel-package-tools ^1.14.1`.
- **Install:** `composer require capell-app/privacy-center`.

Visitors can update cookie preferences through the public consent centre. Admins manage policies, requests, consent evidence, and retention rules; public privacy-request intake is not included.

## Who It Is For

**For developers:** Exporter and eraser registries let packages contribute subject data, while Actions own consent, verification, fulfilment, anonymisation and retention, and manual-review holds persist in `privacy_review_candidates` even when a contributor no longer reports a mailbox match. Operators with request view and update permission inspect held subjects through **Review privacy holds** on the request edit screen, or with `privacy:review-candidates` and the dry-run-by-default `privacy:review-resolve` on the console, then record independently verified outcomes through the existing audited actions; see the [review resolution procedure](docs/review-resolution.md#resolve-a-held-subject-request) and [contributor contract](docs/extension-contracts.md#durable-manual-review). Resolution records a case reference and operator identity; it does not itself link, deliver or erase contributor data.

**For teams:** Operators can keep consent evidence and work privacy requests through a defined admin process instead of tracking them in separate spreadsheets.

## Quick Start

1. Install the package: `composer require capell-app/privacy-center`.
2. Open the package admin surface at `/admin/privacy-center/privacy-requests` and confirm Privacy Centre is available.

## Configure

- **Configuration files:** `config/capell-privacy-center.php`.
- **Commands:** `php artisan privacy:apply-retention`, `php artisan privacy:purge-export-deliveries`, `php artisan privacy:review-candidates`, `php artisan privacy:review-resolve`.

## Limits And Pitfalls

- Install the required Capell packages at the versions in `composer.json`: `capell-app/admin ^1.0.66`, `capell-app/core ^1.0.75`, `capell-app/frontend ^1.0.72`.
- Run migrations before opening package resources or public routes.
- Review middleware, throttling, signatures, and public-output safety in `routes/web.php` before exposing routes.
- Keep the host Laravel scheduler running so package-registered schedules can execute: `privacy:apply-retention (daily; package registered)`, `privacy:purge-export-deliveries (hourly; package registered)`.
- Keep public Blade and cached HTML free of authoring markers, model IDs, permissions, signed editor URLs, and lazy database queries.
- Custom write integrations must preserve invalidation for `privacy-center` cache tags.

## Screens And Workflow

![Privacy requests admin queue](docs/screenshots/privacy-requests-index.png)

![Privacy request workflow actions](docs/screenshots/privacy-request-edit-actions.png)

- Privacy requests admin queue (admin).
- Privacy request workflow actions (admin).
- Privacy retention rules admin list (admin).
- Privacy requests admin queue with admin sidebar menu open (admin).

## Shipped And Deferred Privacy Surfaces

Privacy Centre currently ships admin and console surfaces for consent policy records, privacy requests, retention rules, policy acceptances, retention execution, and audited DSAR handling. It also ships a cache-safe public preference center and banner for cookie consent, with a public runtime (`window.CapellPrivacy`) that gates scripts and embeds on the visitor's choice, but it does not ship a public DSAR intake form.

Current boundaries:

- Public consent: the banner and the public cookie consent preference center record each choice against the site, the cookie policy version and a consent ID; mark third-party scripts with `data-capell-consent` or call `window.CapellPrivacy.allows()`. `RecordConsentAction` can infer a subject from a source model when another package mirrors consent.
- Content-Security-Policy: the runtime loads as a same-origin script from `/privacy/consent-runtime.js`, so cached pages carry no per-request nonce; allow it with `script-src 'self'`. A policy that allows only nonced scripts cannot load it from a cached page.
- Subject data: the cross-package subject-data export/erasure registry is Action-backed through `BuildPrivacyExportAction` and `AnonymizePrivacySubjectAction`.
- Request intake: open requests through `OpenPrivacyRequestAction` or admin workflows until a public DSAR intake route is shipped.
- Delivery: a fulfilled access or export request is sent to the person as a signed, expiring download link with a delivery log; Capell does not email it.
- Site scope: site staff see only their own sites' requests, consent evidence and figures.
- Evidence hashing: configure `CAPELL_PRIVACY_CENTER_HASH_SECRET` before relying on request or consent evidence hashes.
- Admin surface: The admin provider contributes these Filament surfaces: consent policies, consent records, policy acceptances, privacy requests, retention rules, and the overview widget.

## Install Impact

- Required packages: `capell-app/admin`, `capell-app/core`, `capell-app/frontend`.
- Admin navigation: declares `admin-resource: ConsentPolicyResourceContribution`, `admin-resource: ConsentRecordResourceContribution`, `admin-resource: PolicyAcceptanceResourceContribution`, `admin-resource: PrivacyRequestResourceContribution`, `admin-resource: RetentionRuleResourceContribution`; each Filament page or resource controls its own navigation visibility.
- Admin/editor extensions: `dashboard-widget: PrivacyCenterOverviewFilamentWidgetContribution`.
- Permissions: `ViewAny:ConsentPolicy`, `View:ConsentPolicy`, `Create:ConsentPolicy`, `Update:ConsentPolicy`, `Delete:ConsentPolicy`, `ViewAny:ConsentRecord`, `View:ConsentRecord`, `ViewAny:PolicyAcceptance`, `View:PolicyAcceptance`, `ViewAny:PrivacyRequest`, `View:PrivacyRequest`, `Update:PrivacyRequest`, `ViewAny:RetentionRule`, `View:RetentionRule`, `Create:RetentionRule`, `Update:RetentionRule`, `Delete:RetentionRule`; access also governed by package policies: `AbstractPrivacyCenterResourcePolicy`, `ConsentPolicyPolicy`, `ConsentRecordPolicy`, `PolicyAcceptancePolicy`, `PrivacyRequestPolicy`, `RetentionRulePolicy`.
- Public routes: loads `routes/web.php`; registers `PrivacyCenterRoutesContribution`.
- Database changes: package migrations are declared.
- Config: `config/capell-privacy-center.php`.
- Settings: no package settings declared.
- Queues or schedules: scheduled commands `privacy:apply-retention (daily; package registered)`, `privacy:purge-export-deliveries (hourly; package registered)`.
- Cache tags: `privacy-center`.
- Commands: `privacy:apply-retention`, `privacy:purge-export-deliveries`, `privacy:review-candidates`, `privacy:review-resolve`.

## Troubleshooting

| Symptom | Likely cause | Check | Fix |
| --- | --- | --- | --- |
| Package surface is missing after install | Provider or manifest is not loaded | Confirm `capell.json`, package `composer.json`, and provider registration | Reinstall the package, refresh Composer autoload, and clear host caches |
| Admin screen or command fails on missing table | Package migrations have not run | Check the tables listed in `Data Model` | Run host migrations and rerun the focused package test |
| Route returns unexpected output | Route cache, middleware, or signed URL setup does not match the package route file | Check the route files listed in `Technical Shape` | Clear route cache and verify middleware before exposing public routes |
| Background work does not run | Queue worker or declared schedule is not active | Check the jobs and scheduled commands listed in `Technical Shape` | Start the queue worker or host scheduler, then run the focused command or package test |
| Public output leaks unexpected state | Render data, cache variation, or authoring boundary has regressed | Check public Blade, cache tags, and public-output safety tests | Move data loading out of Blade and rerun the package public-output tests |

## Upgrading

No manual steps between minor versions.

Read [CHANGELOG.md](CHANGELOG.md) before upgrading.

## Next Steps

- [Package docs](docs/README.md)
- [Overview](docs/overview.md)
- [Worked extension examples](docs/extension-contracts.md)
- [Admin guide](docs/admin-guide.md)
- Configuration files: [`config/capell-privacy-center.php`](config/capell-privacy-center.php).
- [Troubleshooting](#troubleshooting)
- [Developer reference](docs/reference.md)
- [Marketplace assets](docs/assets/marketplace/)
- [Capell content language plan](../../docs/CONTENT_LANGUAGE_PLAN.md)
- [Capell documentation design system](../../docs/DESIGN_SYSTEM.md)
- [Capell and package ERD notes](../../docs/erd/capell-and-package-erds.md)
- Related packages: [Access Gate](../access-gate/README.md), [Contacts](../contacts/README.md), [Insights](../insights/README.md), [Newsletter](../newsletter/README.md).

<!-- prettier-ignore-end -->
