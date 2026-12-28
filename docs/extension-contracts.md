# Extension and action examples

<!-- Maintained by scripts/generate-package-readmes.php -->

Use the action functions with records and Data objects supplied by your application.
They pass each argument to the package operation and return its result.

These adapters show container registration. Use the owning package registry when
a contract requires contributor discovery.

Contract adapters wrap an existing implementation. Call their registration function
from your service provider with that implementation; tagged contracts keep their declared tag.
Resolve the backend by its concrete class before registration so the replacement contract
does not resolve itself. Static contract metadata uses one backend class per adapter.

## Action `anonymizePrivacySubject`

<!-- example: action anonymizePrivacySubject -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\PrivacyCenter;

function runAnonymizePrivacySubject(\Illuminate\Database\Eloquent\Model $subject, ?int $requestId = null): int
{
    return \Capell\PrivacyCenter\Actions\AnonymizePrivacySubjectAction::run($subject, $requestId);
}
```

## Action `applyRetentionRule`

<!-- example: action applyRetentionRule -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\PrivacyCenter;

function runApplyRetentionRule(\Capell\PrivacyCenter\Models\RetentionRule $rule, ?\Carbon\CarbonInterface $now = null, bool $dryRun = false): \Capell\PrivacyCenter\Data\RetentionExecutionResultData
{
    return \Capell\PrivacyCenter\Actions\ApplyRetentionRuleAction::run($rule, $now, $dryRun);
}
```

## Action `applyRetentionRules`

<!-- example: action applyRetentionRules -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\PrivacyCenter;

function runApplyRetentionRules(?\Carbon\CarbonInterface $now = null): \Illuminate\Support\Collection
{
    return \Capell\PrivacyCenter\Actions\ApplyRetentionRulesAction::run($now);
}
```

## Action `buildPrivacyCenterOverviewStats`

<!-- example: action buildPrivacyCenterOverviewStats -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\PrivacyCenter;

function runBuildPrivacyCenterOverviewStats(): array
{
    return \Capell\PrivacyCenter\Actions\BuildPrivacyCenterOverviewStatsAction::run();
}
```

## Action `buildPrivacyExport`

<!-- example: action buildPrivacyExport -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\PrivacyCenter;

function runBuildPrivacyExport(\Illuminate\Database\Eloquent\Model $subject, string $operation = 'export', ?int $requestId = null): \Capell\PrivacyCenter\Data\PrivacyExportData
{
    return \Capell\PrivacyCenter\Actions\BuildPrivacyExportAction::run($subject, $operation, $requestId);
}
```

## Action `createPrivacyExportDelivery`

<!-- example: action createPrivacyExportDelivery -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\PrivacyCenter;

function runCreatePrivacyExportDelivery(\Capell\PrivacyCenter\Models\PrivacyRequest $privacyRequest, ?\Illuminate\Database\Eloquent\Model $createdBy = null): \Capell\PrivacyCenter\Data\PrivacyExportDeliveryLinkData
{
    return \Capell\PrivacyCenter\Actions\CreatePrivacyExportDeliveryAction::run($privacyRequest, $createdBy);
}
```

## Action `createRetentionRule`

<!-- example: action createRetentionRule -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\PrivacyCenter;

function runCreateRetentionRule(\Capell\PrivacyCenter\Data\RetentionRuleData $ruleData): \Capell\PrivacyCenter\Models\RetentionRule
{
    return \Capell\PrivacyCenter\Actions\CreateRetentionRuleAction::run($ruleData);
}
```

## Action `markPrivacyRequestFulfilled`

<!-- example: action markPrivacyRequestFulfilled -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\PrivacyCenter;

function runMarkPrivacyRequestFulfilled(\Capell\PrivacyCenter\Models\PrivacyRequest $privacyRequest, array $workflowPayload = [], ?\Carbon\CarbonInterface $fulfilledAt = null): \Capell\PrivacyCenter\Models\PrivacyRequest
{
    return \Capell\PrivacyCenter\Actions\MarkPrivacyRequestFulfilledAction::run($privacyRequest, $workflowPayload, $fulfilledAt);
}
```

## Action `openPrivacyRequest`

<!-- example: action openPrivacyRequest -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\PrivacyCenter;

function runOpenPrivacyRequest(\Capell\PrivacyCenter\Data\PrivacyRequestData $requestData, ?\Illuminate\Database\Eloquent\Model $requester = null, ?\Illuminate\Database\Eloquent\Model $subject = null): \Capell\PrivacyCenter\Models\PrivacyRequest
{
    return \Capell\PrivacyCenter\Actions\OpenPrivacyRequestAction::run($requestData, $requester, $subject);
}
```

## Action `recordConsent`

<!-- example: action recordConsent -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\PrivacyCenter;

function runRecordConsent(\Capell\PrivacyCenter\Data\ConsentRecordData $consentData, ?\Illuminate\Database\Eloquent\Model $subject = null, ?\Illuminate\Database\Eloquent\Model $source = null): \Capell\PrivacyCenter\Models\ConsentRecord
{
    return \Capell\PrivacyCenter\Actions\RecordConsentAction::run($consentData, $subject, $source);
}
```

## Action `recordPolicyAcceptance`

<!-- example: action recordPolicyAcceptance -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\PrivacyCenter;

function runRecordPolicyAcceptance(\Capell\PrivacyCenter\Data\PolicyAcceptanceData $acceptanceData, ?\Illuminate\Database\Eloquent\Model $subject = null): \Capell\PrivacyCenter\Models\PolicyAcceptance
{
    return \Capell\PrivacyCenter\Actions\RecordPolicyAcceptanceAction::run($acceptanceData, $subject);
}
```

## Action `registerConsentPolicy`

<!-- example: action registerConsentPolicy -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\PrivacyCenter;

function runRegisterConsentPolicy(\Capell\PrivacyCenter\Data\ConsentPolicyData $policyData): \Capell\PrivacyCenter\Models\ConsentPolicy
{
    return \Capell\PrivacyCenter\Actions\RegisterConsentPolicyAction::run($policyData);
}
```

## Action `submitPublicPrivacyRequest`

<!-- example: action submitPublicPrivacyRequest -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\PrivacyCenter;

function runSubmitPublicPrivacyRequest(\Capell\PrivacyCenter\Data\PublicPrivacyRequestData $data): void
{
    \Capell\PrivacyCenter\Actions\SubmitPublicPrivacyRequestAction::run($data);
}
```

## Action `verifyPublicPrivacyRequest`

<!-- example: action verifyPublicPrivacyRequest -->

```php
<?php
declare(strict_types=1);

namespace App\CapellExamples\PrivacyCenter;

function runVerifyPublicPrivacyRequest(string $reference, string $token, int $siteId, ?string $ip = null): ?\Capell\PrivacyCenter\Models\PrivacyRequest
{
    return \Capell\PrivacyCenter\Actions\VerifyPublicPrivacyRequestAction::run($reference, $token, $siteId, $ip);
}
```

## Durable manual review

`PrivacySubjectEraserRegistry::register($key, $eraser, $requiresReview = null, $honoursRetainedScopes = false, $prepareErasure = null)` accepts a review callback returning `bool|iterable<PrivacyReviewCandidateData>`. Existing registrations without a callback behave as before. A boolean `true` becomes an `unscoped` candidate; structured callbacks return the registered contributor key, candidate morph type, positive integer ID, reason (`email_match`, `foreign_descendant`, or `external_copy` for a copy held by another system) and optional site ID. Do not write `PrivacyReviewCandidate` directly. Registration uses `RegisterPrivacyReviewCandidatesAction` and preserves resolutions during re-detection.

`assertReady($subject, $operation = 'delete', $requestId = null)` and `unresolvedCandidates($subject, $operation = 'delete', $requestId = null)` detect all contributors, then consult every candidate unresolved for that operation, including candidates no longer reported or whose contributor is no longer registered. `assertReady` throws `PrivacyManualReviewRequiredException` before any eraser runs. Detection is persisted before the anonymisation transaction so a review hold survives rollback; readiness is checked again inside that transaction before privacy rows or package erasers change. Candidates first detected inside the transaction are carried with the review exception and registered again after rollback, without depending on re-detection. Callers wrapping the entire workflow in another transaction must not roll back candidate registration when handling a hold.

`BuildPrivacyExportAction::run($subject, $operation = 'export', $requestId = null)` defaults to Export readiness and adds `status: incomplete` and `requires_manual_review: true` for every unresolved contributor. Pass the actual operation and request ID for request fulfilment, for example `BuildPrivacyExportAction::run($subject, 'export', $request->id)`. Erasure/readiness entry points retain the Delete default. Delete is looser than Export for retained scopes; neither operation is universally the strictest. Omitting the request ID gives no delivery credit. Existing exporter completion signals remain authoritative too. New contributors need not write those review flags themselves.

Durable candidate resolutions are single and final, except that an `erased` record its contributor still reports can be corrected to `unrelated`: `linked`, `unrelated` and `erased` release Delete, Access and Export; `retain` releases Delete only while the contributor declares retention support. `erased` records verified supplemental erasure that already removed the legacy data; it does not perform erasure. Resolve through `ResolvePrivacyReviewCandidateAction::run($candidate, $resolution, $resolver, $note, $via = 'console')` using `PrivacyReviewResolution`. The action locks and conditionally updates the candidate in a transaction and refuses another durable resolution. `linked` requires the ownership workflow (`link`) and cannot be recorded through `console` or `admin`; `unrelated` accepts `link`, `console` or `admin`; `retain` and `erased` accept `console` or `admin`. The signed-in admin review records its resolver server-side with the `admin` audit channel. Retention still requires a scoped candidate and a contributor that declares retention support. The resolver must be persisted and the note must contain a case-reference token only.

Delivery is separate evidence in `privacy_review_deliveries`, not a candidate resolution. `RecordPrivacyReviewDeliveryAction::run($candidate, $request, $resolver, $caseReference)` requires an active Processing Access/Export request with the same stored subject tuple, a persisted resolver and the same restricted case-reference token. It refuses a second unconsumed delivery for the same candidate and complete live request scope under its existing lock and logs identifiers only. There is no portable nullable unique index enforcing that rule; writes must use the Action. Deleting a candidate cascades its deliveries. Evidence stores the request's unique public `reference`, subject tuple and operation. Readiness loads the live request and grants credit only for an active Processing request with matching identity, subject and operation and an unconsumed delivery. Incompatible historical rows remain in the audit and do not block fresh delivery for the current scope. Fulfilment sets `consumed_at` in the same transaction as completion, preserving the audit while preventing reuse. Any model status transition out of Processing also sets `consumed_at` on every remaining unconsumed delivery for that request, in the same transaction as the status update. Here `consumed_at` means the evidence is no longer available, including when handling ends through rejection or cancellation. Recording delivery on an inactive request is refused. Fulfilment requires Processing (a completed Fulfilled retry is idempotent); a cancelled status save throws and rolls back consumption. Reopening through `MarkPrivacyRequestVerifiedAction` or a direct model update to Processing needs fresh delivery. A delivery clears only its recorded Access or Export operation for that request, never Delete or a later request. A retained candidate can receive delivery evidence without replacing retention; a delivered candidate can later be linked or recorded as erased without changing its delivery evidence. Existing two/three-argument registrations and readiness calls remain valid.

A contributor whose data is also held by another system, such as a mailing provider, registers `prepareErasure`, a callback returning `iterable<PrivacyReviewCandidateData>`. Each returned candidate uses the `external_copy` reason. `AnonymizePrivacySubjectAction` calls `prepareErasure($subject, $requestId)` only for an erasure, after `assertReadyForExternalErasure` finds no other hold, and before the anonymisation transaction; outstanding external copies do not block their own preparation, so a fulfilment retry re-queues an erasure that ran out of retries. The callback starts that system's erasure (for example by queueing a job) and returns each external copy not yet confirmed. Every returned candidate is registered, and any without a durable resolution throws `PrivacyManualReviewRequiredException`, so `MarkPrivacyRequestFulfilledAction` holds the request for review instead of fulfilling it while the other system still holds the person's data. Nothing local is erased during the hold. Resolve a candidate as `erased` once the other system confirms deletion; the contributor may record that resolution itself with the confirming record as resolver. Another contributor's key is refused.

Missing subject relations are consulted through `unresolvedCandidatesForSubject($subjectType, $subjectId, $operation = 'delete', $requestId = null)`; fulfilment remains under manual review when the subject cannot resolve. `MarkPrivacyRequestFulfilledAction` passes the request's operation and ID to export/readiness, and its Delete path passes the request ID to `AnonymizePrivacySubjectAction::run($subject, $requestId = null)` and registry erasure. Delivery never bypasses any eraser or exporter's independent safety checks.

Historical `resolution = delivered` rows did not store a request ID. The migration therefore leaves their original audit in place and creates no inferred delivery rows. These legacy dispositions are never durable releases, give no delivery credit to any request, and remain visible in `privacy:review-candidates --unresolved`. The enum case remains solely to read those stored rows; the resolver refuses new `delivered` dispositions. Record fresh request-bound delivery after verifying the actual handling; do not infer the original request from timestamps or a subject's later requests. The operator procedure is in [the admin guide](admin-guide.md#resolve-a-held-subject-request).

Retention is opt-in: register with the stable named argument `honoursRetainedScopes: true` only when every erasure path leaves retained candidate scopes and their descendants intact: either by excluding them or by scrubbing the subject's personal data from a retained ancestor in place while preserving the foreign-owned rows and children that depend on it. The default is `false`, preserving existing two/three-argument registrations. Re-registering a key replaces its capability declaration. Both the resolution Action and console (including previews) reject `retain` for contributors without this declaration. Customer Portal does not declare support.

Erasers implementing retention consult `resolvedCandidates($subject, $contributor, PrivacyReviewResolution::Retain)` and exclude exactly those candidate scopes. Resolution is an audited decision, not an eraser: the contributor remains responsible for scoped ownership/link/delivery/retention behaviour. No contributor may treat all records matching a mailbox as owned merely because a candidate was resolved.

Registry-only optional consumers without an installed Privacy Centre or review table retain their legacy review callback behaviour. Installed Privacy Centre never falls back when its required table is missing: diagnostics and readiness fail until migrations run.

### Lifecycle writes bypassing the model

Delivery invalidation is enforced by the `PrivacyRequest` model's save path (and its Actions). Bulk or raw writes that change `status` (query-builder `update()`, `upsert()`, `DB::table('privacy_requests')->update()`) skip it. They are not used by any shipped consumer; a host application that writes statuses in bulk must end the cycle through the model or Actions, or mark the request's unconsumed `privacy_review_deliveries` rows consumed in the same transaction.
