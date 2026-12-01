# Changelog

All notable changes to `capell-app/privacy-center` will be documented in this file.

## Unreleased

- The consent decision on a package route, such as the Insights beacon, now uses the cookie policy of the site the route placed the request on, where it used to look up the site from the route's own URL and so read the host's root site on a site mounted under a path such as `/fr`. A site that cannot be loaded, such as one with no translation for the domain's language, is now reported and treated as no site. The consent decision used to fail the request with a server error, and a consent save used to drop the fault without reporting it.
- When an erasure deliberately keeps records (for example Form Builder submissions under legal hold), the fulfilled request's metadata lists them as `retained.<package>.<reason>` with their ids, so staff can see what was kept and why. Needs Capell Core with `PrivacyErasureReceiptData::retainedRecords`.
- Saving consent now also sets a plain `capell_consent_<category>=granted` signal cookie per granted optional category and removes the others; the consent runtime keeps them in step on every page. Experiments reads `capell_consent_analytics`, so visitors who consent through Privacy Centre are now allocated. The signals are host-only even when a session domain is configured, and a domain-wide copy of a withdrawn signal is removed too.
- A privacy request now keeps the requester's email address, encrypted, so staff can see and reply to it; retention anonymisation and the subject's erasure clear it. A public request with no linked account is held with `requires_subject_link` instead of failing, and **Link account** links an account using the requester's address before fulfilment. Run the new migration. Requests made before it have no stored address; reply to those through the channel the person used.
- `privacy:apply-retention` now cancels public requests whose confirmation link expired and removes the requester email from them, and from fulfilled or rejected requests after `request_contact_retention_days` (30 by default), with or without retention rules. **Link account** is offered only for verified requests in processing.
- The response deadline for a public privacy request now starts when the visitor confirms it, so a request that is never confirmed is no longer overdue.
- Added a daily overdue alert (`privacy:notify-overdue`) that emails configured recipients one digest of open privacy requests past their deadline, once per request, and a static consent script scan (`privacy:scan-consent-scripts`). Added a contract test requiring every privacy export contributor to have an erasure contributor and the other way round, with documented one-sided exemptions.
- Added a public cookie consent preference center and embeddable banner partial that record granular cookie-category decisions through `RecordConsentAction` without exposing policy model IDs or admin internals.
- Added focused admin/scheduled-retention coverage for Privacy Centre workflow actions, retention rule table actions, and command manifest alignment.

- Prepared package metadata and documentation for ongoing Capell 0.0.x package work.
- Added the `privacy:apply-retention` console command, registered it with the package provider, scheduled it daily, and exposed the command/frequency in `capell.json` so retention execution is reachable outside tests.
- Added Action-backed privacy request edit-page workflow actions for marking DSAR requests verified, fulfilled, or rejected without bypassing the audit timestamp fields.
- Expanded README and overview documentation around shipped admin/console surfaces, DSAR export and erasure boundaries, consent mirroring, retention execution, install/config notes, and public-output safety limits.

## 2026-06-03

- Replaced the stub `PrivacyCenterHealthCheck` with real diagnostics matching its `critical` manifest claim: it now verifies every privacy ledger storage table exists, that the five privacy models are registered in the morph map, and that an identity hash secret is configured for consent-evidence hashing. Reports table and morph-alias names only — never hashed values or secrets.
- Hardened `PrivacyIdentifier::hashSecret()` to fail loudly instead of silently falling back to the guessable literal salt `'capell-privacy-center'` when neither `capell-privacy-center.hash_secret` nor `app.key` is configured. A predictable salt would have made hashed compliance evidence (IP, user-agent) trivially reversible across installs.
- Reconciled marketplace copy: `capell.json` `description`/`marketplace.summary` and `composer.json` `description` now share the same buyer-facing summary, leading with the auditable-ledger outcome rather than internal "foundation" plumbing.
- Added tests covering the new health-check pass/fail paths and `PrivacyIdentifier` hash determinism, secret variance, and the fail-loud guard.
