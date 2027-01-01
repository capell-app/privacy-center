# Using Privacy Centre

This guide is for staff who handle privacy requests and owners setting the policy. Every step uses the labels you see on screen. Follow your organisation's legal process alongside these steps.

## Using Privacy Centre (editor how-to)

### How to handle a data request

1. Go to **Privacy centre > Privacy requests**.
2. Open the request, check its type, due date, and workflow details, then verify who is asking with **Mark verified**.
   A request from the public form shows the address the person confirmed as **Requester email**. Reply to that address about the request.
3. The request moves to processing. Complete the required operational work and retain any evidence in the request's workflow details.
4. If the request has no linked account (for example one from the public form), once it is verified use **Link account** and choose the account using the requester's address before fulfilling it. Only matching accounts are listed; check the match first. If none is listed, the person has no account under that address: handle any records held elsewhere through your approved process, then use **Close: no matching person**.
5. For a verified **Delete** request with a resolvable subject, **Erase subject data and fulfil** runs the configured subject anonymisation and erasure immediately; its confirmation explains the contributor, retention and manual-review scope. For an access or export request, use **Record fulfilment**, then **Create download link**, and send the link to the person. **Record fulfilment** itself sends no download. For a request from the public form, finishing it emails the requester the same completion message whatever was found; send any download link separately.
6. Use **Reject** with a reason if the request cannot proceed. The website does not tell the person, so write to them yourself.

![An operator triages access, export, and deletion requests from a single compliance queue.](screenshots/privacy-requests-index.png)

### How to export or erase a customer's data

1. Open the verified request and check that it is in processing.
2. For access or export requests, use **Record fulfilment** and then **Create download link**. The link is shown once. Send it to the person: it opens a page with a **Download my data** button, expires, and works only a few times.
3. For delete requests, confirm the request has a resolvable subject (use **Link account** when it has none), then use **Erase subject data and fulfil** to run configured anonymisation and erasure contributors.
4. Keep the workflow evidence and confirm the fulfilled status updates.

![An operator verifies and completes a data-subject request with audited actions.](screenshots/privacy-request-edit-actions.png)

### How to review retention rules

1. Open the **Retention rules** list.
2. Each rule shows the data domain, record type, retention days, action, and whether it is active.
3. Use **Dry run** to see the affected records before using **Run now**.
4. Active rules are also handled by the scheduled retention job. Adjust a rule if its window or action no longer matches your policy.

![An operator reviews automated data minimisation rules and their retention windows.](screenshots/retention-rules-index.png)

### How to manage consent records

1. Open **Consent records**.
2. Review who granted consent, to which policy version, and when.
3. Use this if a customer or regulator asks for proof.

### How to manage cookie settings

1. Open **Privacy centre > Consent policies**.
2. Create or edit the policy record with a key, version, title, and **Cookie policy** type, then set its effective and published dates as appropriate.
3. The public preference centre records visitors' choices for the built-in cookie categories. Category definitions and banner behaviour are application configuration, not an admin settings form.
4. Visitors change their choice with the **Cookie settings** link at the foot of every page. It is there while the cookie bar is switched on. If you would rather have it elsewhere, link to `/privacy/consent` yourself; the automatic link then goes away.

## Rolling out Privacy Centre (for owners)

### Turn on first

- Consent records and the cookie preference centre. Capture consent correctly before you need to prove it.

### Add when needed

| Need                        | Enable                            |
| --------------------------- | --------------------------------- |
| Handle formal data requests | The **Privacy requests** workflow |
| Show consent history        | **Consent records**               |

### Don't enable yet

- Don't action data requests without your verification and legal process agreed first. Privacy steps must follow policy.

### Who does what

| Role                    | First useful screen                          |
| ----------------------- | -------------------------------------------- |
| Privacy / support staff | **Privacy centre > Privacy requests**        |
| Site owner              | **Consent policies** and **Retention rules** |

## Troubleshooting for editors

| What you see                                | What it means                                                           | What to do                                                                                                                                            |
| ------------------------------------------- | ----------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| A request can't be fulfilled                | It must be verified and in processing                                   | Use **Mark verified** first; for deletion, also confirm the request has a resolvable subject                                                          |
| "Link the requester's account first"        | The request arrived with only an email address                          | Use **Link account** to choose the account using the requester's address, then fulfil again; if no account uses it, use **Close: no matching person** |
| "Not saved: … was changed elsewhere"        | Someone, or the system, changed the same entry while your page was open | Reload the page, check the current details, then make your change again                                                                               |
| "Not saved: the personal data … was erased" | The person was erased after you opened the page                         | Reload the page. What you typed is not kept, because it may repeat erased data                                                                        |
| I can't prove a consent                     | The consent record wasn't captured                                      | Check **Consent records**; ensure consent is recorded going forward                                                                                   |
| The cookie banner shows the wrong options   | Cookie categories or banner behaviour need application configuration    | Ask your developer to update the privacy-centre configuration; policy records do not change the categories                                            |

### Resolve a held subject request

Stored review candidates keep a request on hold even if a mailbox or contributor match changes. Ask an authorised operator to inspect the candidate identifiers and establish ownership, delivery or retention from independent case evidence. Keep personal evidence in the restricted case file.

The [operator resolution procedure](review-resolution.md#resolve-a-held-subject-request) covers dry-run previews, authorised confirmation and the supported decisions. Delivery evidence applies only to the named active Access/Export request; retention releases Delete only where the contributor supports it. A decision does not perform linking, delivery or erasure. Retry fulfilment after all candidates are clear for the requested operation.

### Review holds in the admin

Open a privacy request and choose **Review privacy holds**. The operator must have both view and update permission for that request. Candidates are limited to the request's subject and the operator's permitted sites; a hidden or unresolved candidate continues blocking fulfilment.

The panel shows candidate identifiers, blocked operations for this request, durable decision audit and delivery audit for this request. Check ownership and the outcome against independent evidence held in the restricted case file. Select a candidate and supported verified outcome, enter the case-reference token and confirm. The signed-in operator is recorded automatically; another operator cannot be supplied through the form.

Recording evidence does not perform linking, delivery or erasure. Delivery is bound to the current Processing Access/Export request; retain is accepted only for supported concrete scopes and releases Delete only. Linking remains in the existing ownership-verification workflow. Retry fulfilment after all holds for the operation are clear. The audit remains readable after processing, but further decisions are refused.

## Alert contact changes

When no address is set, overdue requests are announced to the people who may edit them. A site's alert list accepts up to 20 distinct addresses; duplicates are ignored. An overdue request is announced once per deadline, after at least one configured recipient receives it. Adding a contact does not replay previously announced requests. A new contact should review the site's overdue queue when taking responsibility; changing a deadline starts a new announcement cycle. The template scanner reports subdomains and unquoted addresses but ignores HTML/Blade comments. Password-history exports represent an unknown recording date as null.
