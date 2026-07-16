# Privacy Center

<!-- prettier-ignore-start -->

## What it does for you

Privacy Center helps you manage privacy requests, consent records, policies, and retention rules. Verified delete requests can run configured anonymization and erasure work when they are marked fulfilled; access and export delivery follows your approved operational process.

## Your screens

- **Privacy requests**: submitted, processing, fulfilled, rejected, and overdue data requests.
- **Consent records**: who consented to what, and when.
- **Consent policies**: versioned policy records, including cookie-policy records.
- **Retention rules**: active data-minimization rules with dry-run and run-now actions.

## What you can do

- Verify, fulfill, or reject a data request.
- Keep and review consent records.
- Manage consent-policy records and review the public preference-centre evidence.
- Track a request from received to fulfilled.

## Where to find it

Go to **Privacy center** in the admin to handle requests, review consent, and manage policies and retention rules.

## Good to know

- Marking a verified **Delete** request fulfilled runs configured erasure contributors; access and export delivery are handled through your approved process.
- Manage **consent records** so you can show who agreed to what.
- A request moves from submitted or verifying to processing when marked verified; follow your legal process before marking it **fulfilled** or **rejected**.

## Shipped and deferred privacy surfaces

Privacy Center ships a public cookie consent preference center. The cache-safe public preference center is backed by `RecordConsentAction`. `RecordConsentAction` can infer a subject from a source model when another package mirrors consent.

Subject-data handling uses the cross-package subject-data export/erasure registry. Public DSAR intake is not shipped yet, so requests must be opened through `OpenPrivacyRequestAction` or an admin workflow.

---

For how to use Privacy Center, see the [admin guide](admin-guide.md).
For developers: see the [README](../README.md).

<!-- prettier-ignore-end -->
