# Privacy Centre

<!-- prettier-ignore-start -->

Your cookie banner offers Accept optional, Essential only and Choose by category. Each choice is saved by category with the policy version the visitor saw, and a new version asks everyone again. The YouTube and map widgets wait for a yes, as does any script you mark as needing consent. Analytics you haven't marked still load after a no.

A form on your site lets visitors ask to see, correct or delete their data. Staff see the requests in a queue. Once the visitor confirms by email, a request gets a due date, 30 days by default, and an Overdue filter shows late ones. Staff can't add one that arrived by email or phone. The form stays off until your developer switches it on in server settings and you switch it on for the site. Exports and deletions, including Contacts and Newsletter records, wait until staff link the requester's account.

Once a day your named alert contacts get a note of requests newly past due, if your server's scheduler is running. The banner doesn't list the cookies your site sets. Requester addresses are kept encrypted until 30 days after a request closes. Retention rules you set delete or anonymise old consent and request records each day, and a trial run shows how many a rule would affect.

## What it does for you

Privacy Centre helps you manage privacy requests, consent records, policy evidence, and retention rules. Verified delete requests can run registered anonymisation and erasure work when they are marked fulfilled; for access and export requests you create a download link and send it to the person.

## Your screens

- **Privacy requests**: submitted, processing, fulfilled, rejected, and overdue data requests.
- **Consent records**: who consented to what, and when.
- **Policy acceptances**: read-only records of a subject accepting a policy version.
- **Consent policies**: versioned policy-evidence records, including cookie-policy records.
- **Retention rules**: active data-minimisation rules with dry-run and run-now actions.

## What you can do

- Verify, fulfill, or reject a data request.
- Keep and review consent records.
- Manage consent-policy records and review the public preference-centre evidence.
- Track a request from received to fulfilled.
- Dry-run a retention rule before applying it.

## Where to find it

Go to **Privacy Centre** in the admin to handle requests, review consent, and manage policies and retention rules.

## Required setup and access

Set a stable `CAPELL_PRIVACY_CENTER_HASH_SECRET` before collecting evidence. The application key is the fallback, but if neither value exists, consent, policy-acceptance, and request actions that need an identity hash fail instead of using a guessable salt. Changing the secret changes every future hash, so existing email, IP, and user-agent hashes will no longer compare with newly supplied identifiers.

Permissions are separate by resource. Consent records and policy acceptances are read-only and require their `ViewAny` or `View` permissions. Privacy requests additionally require `Update:PrivacyRequest` for the edit workflow. Consent policies and retention rules use their matching `Create`, `Update`, and `Delete` permissions. Global actors bypass these permission checks.

Lists, filters and the site choice in the create forms are limited to the sites an operator is assigned to; an operator with several sites sees a **Site** column. Privacy requests, consent records and policy acceptances with no site are shown only to global staff. Consent policies and retention rules with no site apply to every site: site staff can read them, and only global staff can change them.

The overview widget is controlled by its admin/super-admin role setting rather than these resource permissions. Its counts cover the sites the operator is assigned to and are cached for up to five minutes.

## Public consent preference centre

The cache-safe public preference center is available at `/privacy/consent`. A save is CSRF-protected and rate-limited to 10 requests per minute per consent ID (per IP for a visitor who has none yet) and 60 per minute per IP. It writes one new consent row for every category: **Essential** is always granted, selected optional categories are granted, and every unselected category is denied.

This is an append-only evidence flow. Repeated saves create another full set of rows rather than updating or revoking the earlier set. Public submissions are not linked to a site, subject, or policy version; they store salted IP and user-agent hashes plus `public_preferences` evidence. They are therefore shared records in the admin access model.

The response sets the `capell_privacy_consent` cookie for 180 days (`consent.cookie_lifetime_days`). It holds a random consent ID, the policy version and the granted categories, and the preferences page shows the saved choice from it. It also sets one plain signal cookie per granted optional category, `capell_consent_<category>=granted` (for example `capell_consent_analytics`), and removes the signal cookie of every category not granted. Other packages read these signals instead of parsing the Privacy Centre cookie: Experiments allocates visitors only while `capell_consent_analytics=granted` is present. The consent runtime keeps the signals in step on every page from the page head, so a choice made under an earlier policy version, a refusal, or a Global Privacy Control or Do Not Track signal for analytics and marketing removes them before later scripts run. The signal cookies are not HTTP-only and are not encrypted, because cached pages and browser scripts read them; they hold no personal data. They are host-only, so one site's choice does not reach sibling subdomain sites; when a session domain is configured, a domain-wide copy of each withdrawn signal is removed too.

A Global Privacy Control (`Sec-GPC: 1`) or Do Not Track (`DNT: 1`) signal refuses the categories in Core's `capell.privacy.consent.opt_out_signal_categories` (analytics and marketing by default) whatever the visitor saves: the preferences page shows them off and locked, a save records them as denied, and the runtime answers `false` for them. This matches Core's default consent runtime.

Privacy Centre binds Core's `ConsentDecisionProvider`, so server-side consent checks follow the visitor's saved choice with the same rules: no current choice is undecided, a category they did not grant is refused, and an opt-out signal refuses the opt-out categories. Core's page-view counter records its daily visitor marker only for a visitor who granted analytics here. Named purposes come from Core's `capell.privacy.consent.purposes`; Privacy Centre's own `consent.purposes` map is still read for purposes Core does not name; where both name a purpose, Core's category wins.

While `consent.runtime` is on, Privacy Centre adds the cookie bar and a lasting **Cookie settings** link to every page with the public layout. The link goes into the element marked `data-privacy-consent-place`, else to the end of the site's footer, else to the end of the page. To place it yourself, link to the page of choices or give your link `data-privacy-consent-open`; the automatic one then stays away. Pages with a layout of their own, such as the public Knowledge Base articles, have neither.

Only scripts and frames marked with `data-capell-consent`, and packages that ask `window.CapellPrivacy.allows()`, wait for a yes. When a category is refused, known cookies and stored entries of that category are removed under the site's own address, also on the next page. Add names of your own in `consent.clear`, for example `'marketing' => ['shop_pixel_*']`. Cookies under another company's address cannot be removed by a website. A consent-policy record stores identity, version, dates, and an optional content hash, not the policy document itself; the public preference submission does not automatically attach one.

## Privacy request lifecycle

There is no create screen. Requests arrive through the public form or from an integration that calls `OpenPrivacyRequestAction`, normally with the resolved subject model as well as the request details.

The public form at `/privacy/requests` is off by default. Set `CAPELL_PRIVACY_CENTER_REQUEST_INTAKE=true`, then turn on **Accept privacy requests from visitors** in the site's details; otherwise the form answers 404. The list of privacy requests says which of the two is missing, and shows the address of the form once it is open. A visitor chooses access, erasure, correction or objection and enters an email address. The request is stored as **Verifying** with the salted email hash and the address itself, encrypted with the application key, and a signed, single-use link is emailed to the address. The link expires after `CAPELL_PRIVACY_CENTER_REQUEST_VERIFICATION_EXPIRES_AFTER_HOURS` (24 by default) and works only on the site the request was made on. Opening it shows a confirm button, so mail scanners cannot confirm it; confirming moves the request to **Processing** with **Email confirmation** recorded as the verification method. Submissions are rate limited per IP address and per email, a filled hidden field is silently dropped, every accepted submission gets the same answer, and a second submission for the same open request reuses it instead of creating another. The request has no linked account. Staff see the address as **Requester email** on the request and use it to reply and to send any download link. Before an Access, Export or Delete request can be fulfilled, use **Link account** to choose the account it is about. It is offered only once the request is verified and in **Processing**, so an address nobody has proved they control cannot pick out an account: only accounts of `capell-privacy-center.request_subjects.model` (the application's user model by default) whose `email_column` matches the requester's address are offered, and a linked account is never replaced. The comparison ignores case, Unicode composition and whether the domain is written in Unicode or punycode; a plus address such as `jane+news@` stays distinct from `jane@`. Soft-deleted accounts are offered too, marked as deleted, because their data is still held. Trying to fulfil before an account is linked holds the request with `requires_subject_link` in its workflow details and changes nothing else. When no account uses the address, the person has no account data to erase or copy here: handle records held elsewhere through your approved process, then use **Close: no matching person**. It is refused while any account uses the address, including a soft-deleted one, records `outcome: no_matching_person` in the workflow details with who closed it, and marks the request fulfilled. Whenever a request from the public form is finished, by fulfilment or by this close, the confirmed address is emailed the same completion message, so the requester cannot tell whether their address was known. If that email cannot be sent, the request stays finished and staff are told to reply by hand. A request made before addresses were kept has none, so it cannot be linked: the hold message asks staff to have the person send the request again and to reject the old one with that reason.

The address is kept only while the request needs it. `privacy:apply-retention`, which runs daily, cancels a public request whose confirmation link expired unconfirmed and removes its address, and removes the address from a fulfilled or rejected request `CAPELL_PRIVACY_CENTER_REQUEST_CONTACT_RETENTION_DAYS` (`request_contact_retention_days`, 30 by default) after it closed, and from a cancelled request at once. This happens whether or not any retention rule exists. The person's own data copy includes the address. New requests receive a unique reference.

In the admin, **Mark verified** moves **Submitted** or **Verifying** to **Processing**. **Erase subject data and fulfil** is shown for a **Processing** Delete request and runs configured erasure immediately. Other processing requests use **Record fulfilment**; an Access or Export request then offers **Create download link**, while **Reject** is available until a request is fulfilled, rejected, or cancelled. The underlying Actions do not themselves enforce every UI transition, so integrations must apply the same verification gate.

The response deadline starts when the requester is confirmed, not when the request arrives. A request from the public form has no deadline while it is in **Verifying**: the Due column is empty, the deadline field cannot be edited and the request is never overdue or alerted. **Mark verified** (or the visitor confirming the emailed link) sets the deadline to `privacy_request_due_days` from that moment, up to 3650 days. A request still in **Verifying** that holds a deadline stored by an earlier release is shown without one and gets a fresh deadline when confirmed. Requests opened by staff keep the deadline they were opened with, and a missing one is filled when the request is marked verified.

**Overdue alerts** are sent by `privacy:notify-overdue`, which runs daily. Addresses in `CAPELL_PRIVACY_CENTER_OVERDUE_ALERT_RECIPIENTS` (comma-separated) receive a digest of every site's requests that are past their deadline and still open. A site's own contacts, set on the site's details tab, receive only that site's requests, and an address in both lists receives everything. A digest names references, request types and deadlines only. A request is announced once, whichever list reached it, and again only if its deadline is later moved past that announcement. Each address is sent its own digest: if one address is rejected, the failure is logged with the address and error class only, the other recipients still receive theirs, and the command still exits 0 as long as every overdue request reached at least one recipient. A request is marked announced once at least one of its recipients received it. The command exits with failure when at least one overdue request reached no recipient at all (for example after mail credentials change), and that request is tried again on the next run. A rejected address is not sent a request that another recipient received, so resend those by hand once the address is fixed. A request with no recipient is not marked announced and the command logs a warning, so check the application log if you rely on the schedule. Turn alerts off with `CAPELL_PRIVACY_CENTER_OVERDUE_ALERTS=false`.

**Review privacy holds** requires both view and update permission for the request, checks candidate subject and site scope, and records the signed-in operator through the existing audited actions. It shows identifiers and request-scoped audit history; evidence may be recorded only while Processing. See the [review procedure](review-resolution.md#filament-review).

For access, export, rectification, restriction, and objection requests, fulfilment records the status, time, and workflow payload only. For a fulfilled Access or Export request, **Create download link** then builds the person's data as an encrypted file and shows staff a signed link once, to send to the person. The link expires and allows a few downloads. Opening it shows a button, and only the button downloads, so a mail scanner that follows the link uses nothing up. No email is sent.

A Delete request cannot be fulfilled unless its linked subject still resolves; one whose subject no longer resolves is held for manual review instead. Fulfilment clears that subject's links, hashes, evidence, and metadata in Privacy Centre, and the requester email on the subject's other requests (the request being fulfilled keeps it so staff can confirm the erasure to the person), then runs every contributor in the cross-package subject-data export/erasure registry. It does not inherently delete the subject model itself; only registered package erasers handle their own records. If a contributor throws, fulfilment stops and the request is not marked fulfilled; resolve the failure before retrying.

Workflow payloads, request metadata, rejection reasons, consent evidence, and policy metadata are ordinary plaintext database values. IP and user-agent evidence and the email used to match requests are hashed rather than encrypted. The requester email on a request is encrypted with the application key: keep earlier keys in `APP_PREVIOUS_KEYS` when rotating it, or the stored addresses can no longer be read. It is removed on the schedule above, and earlier by a retention rule that anonymises or deletes privacy requests; subject model types and IDs remain ordinary relational values until anonymisation. Restrict database and backup access accordingly.

## Retention rules

Treat **Retention rules** as destructive administrator tooling:

- **Record type** is required and offers only Consent Record, Policy Acceptance and Privacy Request, the types the retention actions implement. A rule stored with a blank or non-model class by other means fails the retention run.
- A rule with a site ID adds a `site_id` filter; a blank site applies across all sites. **Data domain**, **Legal basis**, and **Metadata** are descriptive and do not narrow the query.
- The retention period is at least 1 day. A rule stored with 0 by an earlier release or by other means still matches every record dated up to the time of the run.
- The cutoff uses `decided_at` for consent records, `accepted_at` for policy acceptances, `submitted_at` for privacy requests, and `created_at` for every other model.
- Every action skips records on legal hold, records a reviewer chose to retain, privacy requests that are not fulfilled or rejected, and records of a subject whose own request is still open; the run reports these as held.
- **Delete** deletes matching records one at a time, so model events, observers and soft deletes apply, and a listener that cancels a delete keeps that record. The package-owned privacy models are not soft-deletable, so this is irreversible for them. **Anonymize** clears the identity and evidence fields of Consent Record, Policy Acceptance and Privacy Request (including the requester email) record by record; a rule for any other model fails with an error instead of changing anything. **Review** writes a `retention_review` entry into the record's metadata and fails when the target does not support that field.
- **Dry run** counts matching rows without changing them. **Run now** applies the selected rule even when it is inactive. Always dry-run against a current backup before enabling or running Delete.

**Dry run** and **Run now** require update permission on the rule (`Update:RetentionRule`) and the rule's site: site staff can run only their own site's rules, and a rule with no site, which applies to every site, can be run only by global staff. Viewing rules alone does not allow either action.

The package schedules `privacy:apply-retention` daily with overlap prevention and single-server locking. Only active rules are included in that scheduled command. Keep Laravel's scheduler running; one invalid rule or execution exception is reported and does not stop the rules after it. There is no immediate per-rule retry, so the next daily run is the next automatic attempt.

## Good to know

- Marking a verified **Delete** request fulfilled runs configured erasure contributors; for access and export, **Create download link** makes the link you send to the person.
- Consent records and policy acceptances are evidence ledgers, not editable preference profiles.
- Site deletion cascades its site-linked privacy records. Shared records with no site remain.

## Shipped and deferred privacy surfaces

Privacy Centre ships a public cookie consent preference center. The cache-safe public preference center is backed by `RecordConsentAction`. `RecordConsentAction` can infer a subject from a source model when another package mirrors consent, but only when that package has already loaded a `subject` or `visit` relation.

- Consent site binding: the banner and the preference form post the page's signed site reference with every choice, and the choice is recorded for the site it names, which must be served on the request's own origin. The Origin and Referer headers only confirm the post came from that origin; a missing Referer and `Origin: null` are accepted, so saves work under any Referrer-Policy. The banner's "Manage preferences" link carries the same reference, so the preference page, its form and its redirect all belong to the site the visitor came from. A save without a reference is accepted only when one site is served on the origin. Anything else is refused with a 422, which the preference page shows, and nothing is recorded. Choices are recorded with no site only when no site domain is active. Privacy Centre implements Core's `RevisesConsentDecisions`: `latestDecision()` returns the latest stored record for a subject, site and category (highest ID) with its judged decision, so queued integrations can act only while the grant they stamped is still that record. `ConsentDecisionsChanged` carries the first record ID its own save wrote.

Subject-data handling uses the cross-package subject-data export/erasure registry. Requests come from the optional public form at `/privacy/requests`, from `OpenPrivacyRequestAction` or from another package's controlled admin workflow.

---

For how to use Privacy Centre, see the [admin guide](admin-guide.md).
For developers: see the [README](../README.md).

<!-- prettier-ignore-end -->
