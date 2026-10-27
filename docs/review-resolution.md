# Privacy review operations

### Resolve a held subject request

Review candidates are durable records. Changing a mailbox or removing a contributor's current match does not release a held Delete, Access or Export request. List the stored identifiers using a request ID, or the subject's stored morph type and ID:

```bash
php artisan privacy:review-candidates --request=123 --unresolved
php artisan privacy:review-candidates --subject-type=user --subject-id=42 --unresolved
```

The table shows candidate IDs, contributors, reasons, candidate types/IDs, durable resolutions, blocked operations and delivery IDs with their request IDs and timestamps. It does not print record content. `--unresolved` lists every candidate that still blocks any operation, including candidates with deliveries and retained candidates that still block Access/Export. The operations column is conservative across requests: deliveries do not remove those holds for other requests. `--all` lists every row, including durable decisions that release all operations; omitting both flags also lists every row. Do not combine `--all` and `--unresolved`. A request without a subject cannot identify its original scope after erasure; use the original subject scope or the candidate ID instead.

Investigate ownership and any required delivery or retention outside the command. Resolve each candidate with a case reference and the ID of an existing operator in the configured `auth.providers.users.model`:

```bash
php artisan privacy:review-resolve 17 --resolution=unrelated --note=CASE-2026-123 --operator=7
php artisan privacy:review-resolve 17 --resolution=unrelated --note=CASE-2026-123 --operator=7 --confirm
```

The first command is a dry run. Only `--confirm` writes. Notes must be case-reference tokens (letters, numbers, `.`, `_`, `:`, `/`, `#`, `-`, at most 500 characters), never messages, email addresses or other record content. The console records the supplied operator identity; access to this command must be restricted to authorised operators.

- `unrelated`: the candidate does not belong to this subject.
- `delivered`: records separate delivery evidence for a named Access/Export request. Add `--request=REQUEST_ID` to both preview and confirmation. It never resolves the candidate itself or releases Delete; the same candidate still blocks every later request unless a durable decision releases that operation. The request must be actively Processing. The command refuses another unconsumed delivery for the same candidate and live request scope. Fulfilment or any model transition out of Processing consumes that evidence and preserves its audit, including rejection and cancellation; reopening the request requires fresh delivery. An inactive request cannot receive delivery evidence or be fulfilled (an already Fulfilled retry remains idempotent). Credit requires the live request's reference, subject tuple and operation to match the recorded evidence.
- `erased`: record that independently verified supplemental erasure has removed this candidate's legacy data. Releases Delete, Access and Export; does not itself erase anything.
- `retain`: retain this specific candidate under the case's recorded basis. Accepted only when the contributor explicitly declares that its eraser honours retained scopes; otherwise both preview and confirmation refuse it. Releases Delete only, never Access/Export. Customer Portal does not support this disposition.
- `linked`: reserved for an ownership-linking workflow through `ResolvePrivacyReviewCandidateAction` with `via: 'link'`; unavailable from the console. Linking must be completed and verified by that workflow before recording the resolution. The same workflow records `unrelated` with `via: 'link'` for other subjects' candidates on the record it just linked, because that record now provably belongs to its owner.

Legacy boolean contributors produce an `unscoped` candidate with ID `0`. Only `unrelated` or `erased` can durably resolve it; a request-bound delivery is also supported; `retain` and `linked` require a concrete candidate scope. Existing contributor erasers and exporters still enforce their own ownership checks: a resolution does not bypass those checks or perform linking, delivery or retention itself.

A second durable resolution is refused. Deliveries and the durable decision are independent: after delivery, verified linking or supplemental erasure can record `linked` or `erased`; after `retain`, fresh delivery can clear a named Access/Export without changing retention. Re-detection updates only `last_seen_at` and preserves the original detection and audited disposition. The resolution stores the operator morph identity, timestamp, channel and case reference; the notice log contains identifiers and the resolution only. Retry fulfilment after every candidate is resolved for the requested operation. Missing subject relations keep Access/Export under manual review; the persisted subject tuple still identifies their candidates. Successful fulfilment records `review_resolutions` as IDs and dispositions only in the workflow payload.

For Customer Portal ownership recovery, preview `php artisan capell-customer-portal:link-legacy-account ACCOUNT OWNER_MORPH_ALIAS OWNER_ID --site=SITE_ID`. Confirm only after independent verification with `--operator=OPERATOR_ID --note=CASE_REFERENCE --confirm`. The operator must exist in the configured user model; the note uses the token validation above. The linked owner remains the target identity, while the supplied operator is recorded as resolver for both `linked` and other subjects' `unrelated` decisions. Existing owner-account conflicts are refused. See [Customer Portal recovery](../../customer-portal/docs/overview.admin.md#recover-legacy-privacy-records).

For supplemental delivery, use the existing interface with the request ID:

```bash
php artisan privacy:review-resolve 17 --resolution=delivered --request=123 --note=CASE-2026-123 --operator=7
php artisan privacy:review-resolve 17 --resolution=delivered --request=123 --note=CASE-2026-123 --operator=7 --confirm
```

Historical `delivered` candidate rows lack an original request identifier. The delivery-table migration preserves them in place with their old audit, does not infer a delivery row, and treats them as unresolved for every operation. They remain in `--unresolved` output. Recheck the case and record fresh request-bound delivery, or the verified durable outcome. A previous delivery is never evidence that subsequently accumulated data has been delivered.

### Filament review

The privacy request edit screen offers **Review privacy holds** to operators with both view and update permission for the request. Candidate site access is checked separately. Only identifiers and audit references are displayed, and delivery history is scoped to the current request. The form uses the same audited resolution and delivery actions described above, records the signed-in resolver, and marks durable decisions with `resolved_via = admin`. Decisions require an active Processing request, a case-reference token and explicit verification confirmation. Existing console defaults and historical audit rows remain valid.
