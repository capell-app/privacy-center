# Privacy Centre

<!-- prettier-ignore-start -->

Your cookie banner offers Accept optional cookies, Use essential cookies only and Choose by category. Each choice is saved by category with the policy version the visitor saw, and a new version asks everyone again. The YouTube and map widgets wait for a yes, as does any script you mark as needing consent. Analytics you haven't marked still load after a no.

A form on your site lets visitors ask to see, correct or delete their data. Staff see the requests in a queue. Once the visitor confirms by email, a request gets a due date, 30 days by default, and an Overdue filter shows late ones. Staff can't add one that arrived by email or phone. The form stays off until your developer switches it on in server settings and you switch it on for the site. Exports and deletions, including Contacts and Newsletter records, wait until staff link the requester's account.

Once a day your named alert contacts get a note of requests newly past due, if your server's scheduler is running. The banner doesn't list the cookies your site sets. Requester addresses are kept encrypted until 30 days after a request closes. Retention rules you set delete or anonymise old consent and request records each day, and a trial run shows how many a rule would affect.

- **Price and availability:** Check current availability and price on the [Capell Marketplace listing](https://capell.app/marketplace/extensions/privacy-center).
- **Licence:** Check the licence terms on the [Capell Marketplace listing](https://capell.app/marketplace/extensions/privacy-center).
- **Requires:** `PHP ^8.4`, `capell-app/admin ^1.0.78`, `capell-app/core ^1.0.82`, `capell-app/frontend ^1.0.72`, `filament/filament ^5.12.1`, `filament/support ^5.12.1`, `laravel/framework ^12.61.1|^13.12.0`, `lorisleiva/laravel-actions ^2.8`, `spatie/laravel-data ^4.5`, `spatie/laravel-package-tools ^1.14.1`.
- **Install:** `composer require capell-app/privacy-center`.

## Quick Start

1. Install the package: `composer require capell-app/privacy-center`.
2. Open the package admin surface at `/admin/privacy-center/privacy-requests` and confirm Privacy Centre is available.

## For Developers

Exporter and eraser registries let packages contribute subject data, while Actions own consent, verification, fulfilment, anonymisation and retention, and manual-review holds persist in `privacy_review_candidates` even when a contributor no longer reports a mailbox match. Operators with request view and update permission inspect held subjects through **Review privacy holds** on the request edit screen, or with `privacy:review-candidates` and the dry-run-by-default `privacy:review-resolve` on the console, then record independently verified outcomes through the existing audited actions; see the [review resolution procedure](docs/review-resolution.md#resolve-a-held-subject-request) and [contributor contract](docs/extension-contracts.md#durable-manual-review). Resolution records a case reference and operator identity; it does not itself link, deliver or erase contributor data.

## Configure

- **Configuration files:** `config/capell-privacy-center.php`.
- **Commands:** `php artisan privacy:apply-retention`, `php artisan privacy:notify-overdue`, `php artisan privacy:purge-export-deliveries`, `php artisan privacy:review-candidates`, `php artisan privacy:review-resolve`, `php artisan privacy:scan-consent-scripts`.

## Limits And Pitfalls

- Install the required Capell packages at the versions in `composer.json`: `capell-app/admin ^1.0.78`, `capell-app/core ^1.0.82`, `capell-app/frontend ^1.0.72`.
- Run migrations before opening package resources or public routes.
- Review middleware, throttling, signatures, and public-output safety in `routes/web.php` before exposing routes.
- Keep the host Laravel scheduler running so package-registered schedules can execute: `privacy:apply-retention (daily; package registered)`, `privacy:notify-overdue (daily; package registered)`, `privacy:purge-export-deliveries (hourly; package registered)`.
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

Privacy Centre currently ships admin and console surfaces for consent policy records, privacy requests, retention rules, policy acceptances, retention execution, and audited DSAR handling. It also ships a cache-safe public preference center and banner for cookie consent, with a public runtime (`window.CapellPrivacy`) that gates scripts and embeds on the visitor's choice, and an optional public privacy-request form that is off by default.

Current boundaries:

- Public consent: the banner and the public cookie consent preference center record each choice against the site, the cookie policy version and a consent ID; mark third-party scripts with `data-capell-consent` or call `window.CapellPrivacy.allows()`. `RecordConsentAction` can infer a subject from a source model when another package mirrors consent.
- Content-Security-Policy: the runtime loads as a same-origin script from `/privacy/consent-runtime.js`, so cached pages carry no per-request nonce; allow it with `script-src 'self'`. A policy that allows only nonced scripts cannot load it from a cached page.
- Subject data: the cross-package subject-data export/erasure registry is Action-backed through `BuildPrivacyExportAction` and `AnonymizePrivacySubjectAction`.
- Request intake: `/privacy/requests` lets a visitor ask for access, erasure, correction or an objection by email. It is off by default: set `CAPELL_PRIVACY_CENTER_REQUEST_INTAKE=true`, then turn on **Accept privacy requests from visitors** in each site's details. A request is stored unverified and joins the queue as **Processing**, with email confirmation recorded as the verification method, only after the visitor confirms it from a signed, single-use link that expires after 24 hours by default. The form is rate limited per address and per email, ignores submissions that fill its hidden field, answers every accepted submission the same way, and reuses an open request for the same email and type. Integrations can still open requests through `OpenPrivacyRequestAction`.
- Delivery: a fulfilled access or export request is sent to the person as a signed, expiring download link with a delivery log; Capell does not email it.
- Site scope: site staff see only their own sites' requests, consent evidence and figures.
- Evidence hashing: configure `CAPELL_PRIVACY_CENTER_HASH_SECRET` before relying on request or consent evidence hashes.
- Admin surface: The admin provider contributes these Filament surfaces: consent policies, consent records, policy acceptances, privacy requests, retention rules, and the overview widget.

## Install Impact

- Required packages: `capell-app/admin`, `capell-app/core`, `capell-app/frontend`.
- Admin navigation: declares `admin-page: PrivacyCenterClusterContribution`, `admin-resource: ConsentPolicyResourceContribution`, `admin-resource: ConsentRecordResourceContribution`, `admin-resource: PolicyAcceptanceResourceContribution`, `admin-resource: PrivacyRequestResourceContribution`, `admin-resource: RetentionRuleResourceContribution`; each Filament page or resource controls its own navigation visibility.
- Admin/editor extensions: `dashboard-widget: PrivacyCenterOverviewFilamentWidgetContribution`, `schema-extender: PrivacyCenterSiteSchemaExtenderContribution`.
- Permissions: `ViewAny:ConsentPolicy`, `View:ConsentPolicy`, `Create:ConsentPolicy`, `Update:ConsentPolicy`, `Delete:ConsentPolicy`, `ViewAny:ConsentRecord`, `View:ConsentRecord`, `ViewAny:PolicyAcceptance`, `View:PolicyAcceptance`, `ViewAny:PrivacyRequest`, `View:PrivacyRequest`, `Update:PrivacyRequest`, `ViewAny:RetentionRule`, `View:RetentionRule`, `Create:RetentionRule`, `Update:RetentionRule`, `Delete:RetentionRule`; access also governed by package policies: `AbstractPrivacyCenterResourcePolicy`, `ConsentPolicyPolicy`, `ConsentRecordPolicy`, `PolicyAcceptancePolicy`, `PrivacyRequestPolicy`, `RetentionRulePolicy`.
- Public routes: loads `routes/web.php`; registers `PrivacyCenterRoutesContribution`.
- Database changes: package migrations are declared.
- Config: `config/capell-privacy-center.php`.
- Settings: no package settings declared.
- Queues or schedules: scheduled commands `privacy:apply-retention (daily; package registered)`, `privacy:notify-overdue (daily; package registered)`, `privacy:purge-export-deliveries (hourly; package registered)`.
- Cache tags: `privacy-center`.
- Commands: `privacy:apply-retention`, `privacy:notify-overdue`, `privacy:purge-export-deliveries`, `privacy:review-candidates`, `privacy:review-resolve`, `privacy:scan-consent-scripts`.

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
