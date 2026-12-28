<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Actions\AnonymizePrivacySubjectAction;
use Capell\PrivacyCenter\Actions\ApplyRetentionRuleAction;
use Capell\PrivacyCenter\Actions\ApplyRetentionRulesAction;
use Capell\PrivacyCenter\Actions\BuildPrivacyExportAction;
use Capell\PrivacyCenter\Actions\CreateRetentionRuleAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestFulfilledAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestVerifiedAction;
use Capell\PrivacyCenter\Actions\OpenPrivacyRequestAction;
use Capell\PrivacyCenter\Actions\RecordConsentAction;
use Capell\PrivacyCenter\Actions\RecordPolicyAcceptanceAction;
use Capell\PrivacyCenter\Actions\RegisterConsentPolicyAction;
use Capell\PrivacyCenter\Actions\RejectPrivacyRequestAction;
use Capell\PrivacyCenter\Actions\ResolvePrivacyReviewCandidateAction;
use Capell\PrivacyCenter\Data\ConsentPolicyData;
use Capell\PrivacyCenter\Data\ConsentRecordData;
use Capell\PrivacyCenter\Data\PolicyAcceptanceData;
use Capell\PrivacyCenter\Data\PrivacyRequestData;
use Capell\PrivacyCenter\Data\RetentionRuleData;
use Capell\PrivacyCenter\Enums\ConsentDecision;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Enums\PolicyType;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Enums\RetentionAction;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\PrivacyRequestResource;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Models\PolicyAcceptance;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Models\RetentionRule;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Capell\PrivacyCenter\Support\PrivacySubjectExporterRegistry;
use Capell\PrivacyCenter\Tests\Fixtures\PrivacyCenterTestConsentSource;
use Capell\PrivacyCenter\Tests\Fixtures\PrivacyCenterTestSubject;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Carbon\CarbonImmutable;
use Filament\Notifications\NotificationMailbox;
use Filament\Notifications\NotificationsServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Schema;

require_once dirname(__DIR__) . '/autoload.php';

uses(PrivacyCenterTestCase::class);

it('loads the privacy center foundation tables', function (): void {
    expect(Schema::hasTable('privacy_consent_policies'))->toBeTrue()
        ->and(Schema::hasTable('privacy_consent_records'))->toBeTrue()
        ->and(Schema::hasTable('privacy_policy_acceptances'))->toBeTrue()
        ->and(Schema::hasTable('privacy_retention_rules'))->toBeTrue()
        ->and(Schema::hasTable('privacy_requests'))->toBeTrue();
});

it('records consent policy acceptance privacy requests retention and export workflows', function (): void {
    request()->server->set('REMOTE_ADDR', '203.0.113.42');
    request()->headers->set('User-Agent', 'Privacy Center Test Browser');

    $siteId = $this->createPrivacyCenterSite();
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Ada Example']);

    $policy = RegisterConsentPolicyAction::run(new ConsentPolicyData(
        key: 'privacy',
        version: '2026-05-31',
        title: 'Privacy Policy',
        type: PolicyType::Privacy,
        siteId: $siteId,
        contentHash: str_repeat('a', 64),
        publishedAt: now(),
    ));
    $policyKey = $policy->getKey();

    throw_unless(is_int($policyKey), RuntimeException::class, 'Expected an integer consent policy key.');

    $consent = RecordConsentAction::run(new ConsentRecordData(
        category: CookieCategory::Analytics,
        decision: ConsentDecision::Granted,
        siteId: $siteId,
        policyId: $policyKey,
        policyVersion: $policy->version,
        jurisdiction: 'GB',
        evidence: ['surface' => 'cookie-banner'],
    ), $subject);

    $acceptance = RecordPolicyAcceptanceAction::run(new PolicyAcceptanceData(
        policyKey: $policy->key,
        policyVersion: $policy->version,
        policyType: $policy->type,
        siteId: $siteId,
        policyId: $policyKey,
        context: 'registration',
    ), $subject);

    $retentionRule = CreateRetentionRuleAction::run(new RetentionRuleData(
        dataDomain: 'privacy-center',
        retentionDays: 365,
        siteId: $siteId,
        recordType: ConsentRecord::class,
        action: RetentionAction::Anonymize,
        legalBasis: 'consent-audit',
    ));

    $privacyRequest = OpenPrivacyRequestAction::run(new PrivacyRequestData(
        type: PrivacyRequestType::Export,
        siteId: $siteId,
        email: 'Ada@Example.test',
        workflowPayload: ['source' => 'self-service'],
    ), subject: $subject);

    $export = BuildPrivacyExportAction::run($subject);
    MarkPrivacyRequestVerifiedAction::run($privacyRequest);
    $fulfilledRequest = MarkPrivacyRequestFulfilledAction::run($privacyRequest, ['exported' => true]);

    expect($consent->category)->toBe(CookieCategory::Analytics)
        ->and($consent->decision)->toBe(ConsentDecision::Granted)
        ->and($consent->subject_type)->toBe(PrivacyCenterTestSubject::class)
        ->and($consent->ip_hash)->toHaveLength(64)
        ->and($consent->user_agent_hash)->toHaveLength(64)
        ->and($acceptance->policy_key)->toBe('privacy')
        ->and($acceptance->accepted_at)->not->toBeNull()
        ->and($retentionRule->action)->toBe(RetentionAction::Anonymize)
        ->and($privacyRequest->reference)->toStartWith('PR-')
        ->and($privacyRequest->email_hash)->toHaveLength(64)
        ->and($fulfilledRequest->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($export->isEmpty())->toBeFalse()
        ->and($export->consentRecords)->toHaveCount(1)
        ->and($export->policyAcceptances)->toHaveCount(1)
        ->and($export->privacyRequests)->toHaveCount(1)
        ->and(array_key_exists('ip_hash', $export->consentRecords[0]))->toBeFalse()
        ->and(array_key_exists('email_hash', $export->privacyRequests[0]))->toBeFalse();
});

it('anonymizes package-owned subject links for delete workflows', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Delete Me']);

    RecordConsentAction::run(new ConsentRecordData(
        category: CookieCategory::Marketing,
        decision: ConsentDecision::Withdrawn,
        siteId: $siteId,
        evidence: ['surface' => 'footer-link'],
    ), $subject);

    RecordPolicyAcceptanceAction::run(new PolicyAcceptanceData(
        policyKey: 'cookie',
        policyVersion: '2026-05-31',
        policyType: PolicyType::Cookie,
        siteId: $siteId,
    ), $subject);

    OpenPrivacyRequestAction::run(new PrivacyRequestData(
        type: PrivacyRequestType::Delete,
        siteId: $siteId,
        email: 'delete@example.test',
    ), subject: $subject);

    $affectedRecords = AnonymizePrivacySubjectAction::run($subject);

    expect($affectedRecords)->toBe(3)
        ->and(ConsentRecord::query()->first()?->subject_type)->toBeNull()
        ->and(PolicyAcceptance::query()->first()?->subject_type)->toBeNull()
        ->and(PrivacyRequest::query()->first()?->email_hash)->toBeNull();
});

it('erases a delete request subject before marking the request fulfilled', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Delete Before Fulfilment']);

    RecordConsentAction::run(new ConsentRecordData(
        category: CookieCategory::Marketing,
        decision: ConsentDecision::Granted,
        siteId: $siteId,
    ), $subject);

    $privacyRequest = OpenPrivacyRequestAction::run(new PrivacyRequestData(
        type: PrivacyRequestType::Delete,
        siteId: $siteId,
        email: 'delete-before-fulfilment@example.test',
        workflowPayload: ['operator_note' => 'erase it'],
    ), subject: $subject);

    MarkPrivacyRequestVerifiedAction::run($privacyRequest);
    $fulfilledRequest = MarkPrivacyRequestFulfilledAction::run($privacyRequest);

    expect($fulfilledRequest->status)->toBe(PrivacyRequestStatus::Fulfilled);
    expect($fulfilledRequest->fulfilled_at)->not->toBeNull();
    expect($fulfilledRequest->getAttribute('subject_type'))->toBeNull()
        ->and($fulfilledRequest->getAttribute('subject_id'))->toBeNull()
        ->and($fulfilledRequest->email_hash)->toBeNull()
        ->and($fulfilledRequest->workflow_payload)->toBe([
            'erasure_completed' => true,
            'erased_records' => 2,
        ])
        ->and(ConsentRecord::query()->first()?->subject_type)->toBeNull();
});

it('refuses to mark an unlinked delete request fulfilled', function (): void {
    $privacyRequest = PrivacyRequest::query()->create([
        'reference' => 'PR-DELETE-NO-SUBJECT',
        'type' => PrivacyRequestType::Delete,
        'status' => PrivacyRequestStatus::Processing,
        'submitted_at' => now(),
    ]);

    $result = MarkPrivacyRequestFulfilledAction::run($privacyRequest);

    expect($result->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($result->fulfilled_at)->toBeNull()
        ->and(data_get($result->workflow_payload, 'requires_subject_link'))->toBeTrue()
        ->and(data_get($result->workflow_payload, 'erasure_completed'))->toBeFalse();
});

it('runs registered package erasers when anonymizing a privacy subject', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Erase Across Packages']);
    $erasedSubjectId = null;

    resolve(PrivacySubjectEraserRegistry::class)->register(
        'fixture-package',
        function (Model $erasableSubject) use (&$erasedSubjectId): int {
            $erasedSubjectId = $erasableSubject->getKey();

            return 2;
        },
    );

    RecordConsentAction::run(new ConsentRecordData(
        category: CookieCategory::Marketing,
        decision: ConsentDecision::Granted,
        siteId: $siteId,
    ), $subject);

    $affectedRecords = AnonymizePrivacySubjectAction::run($subject);

    expect($affectedRecords)->toBe(3)
        ->and($erasedSubjectId)->toBe($subject->getKey())
        ->and(resolve(PrivacySubjectEraserRegistry::class)->registeredKeys())->toBe(['fixture-package']);
});

it('includes registered package exporters in a privacy export', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Export Across Packages']);

    resolve(PrivacySubjectExporterRegistry::class)->register(
        'fixture-package',
        static fn (Model $exportableSubject): array => [
            'subject_id' => $exportableSubject->getKey(),
            'records' => [['status' => 'owned']],
        ],
    );

    resolve(PrivacySubjectExporterRegistry::class)->register(
        'empty-package',
        static fn (Model $exportableSubject): array => [],
    );

    $export = BuildPrivacyExportAction::run($subject);

    expect($export->isEmpty())->toBeFalse()
        ->and($export->packageData)->toBe([
            'fixture-package' => [
                'subject_id' => $subject->getKey(),
                'records' => [['status' => 'owned']],
            ],
        ])
        ->and(resolve(PrivacySubjectExporterRegistry::class)->registeredKeys())
        ->toBe(['fixture-package', 'empty-package']);
});

it('keeps mirrored consent exportable and erasable when the source carries a loaded visit subject', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Insights Visitor']);
    $source = PrivacyCenterTestConsentSource::query()
        ->create(['visit_id' => $subject->getKey()])
        ->load('visit');

    $consent = RecordConsentAction::run(new ConsentRecordData(
        category: CookieCategory::Analytics,
        decision: ConsentDecision::Granted,
        siteId: $siteId,
        evidence: ['surface' => 'insights-consent'],
        metadata: ['source_package' => 'capell-app/insights'],
    ), source: $source);

    $export = BuildPrivacyExportAction::run($subject);
    $affectedRecords = AnonymizePrivacySubjectAction::run($subject);

    expect($consent->subject_type)->toBe(PrivacyCenterTestSubject::class)
        ->and($consent->subject_id)->toBe($subject->getKey())
        ->and($consent->source_type)->toBe(PrivacyCenterTestConsentSource::class)
        ->and($consent->source_id)->toBe($source->getKey())
        ->and($export->consentRecords)->toHaveCount(1)
        ->and($export->consentRecords[0]['metadata'])->toBe(['source_package' => 'capell-app/insights'])
        ->and($affectedRecords)->toBe(1)
        ->and($consent->refresh()->subject_type)->toBeNull()
        ->and($consent->source_type)->toBeNull();
});

it('marks privacy requests verified and rejected through workflow actions', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $submittedAt = CarbonImmutable::parse('2026-06-01 09:00:00', 'UTC');
    $verifiedAt = CarbonImmutable::parse('2026-06-01 10:00:00', 'UTC');
    $rejectedAt = CarbonImmutable::parse('2026-06-01 11:00:00', 'UTC');

    $requestForVerification = OpenPrivacyRequestAction::run(new PrivacyRequestData(
        type: PrivacyRequestType::Access,
        siteId: $siteId,
        email: 'verify@example.test',
        submittedAt: $submittedAt,
    ));
    $requestForRejection = OpenPrivacyRequestAction::run(new PrivacyRequestData(
        type: PrivacyRequestType::Delete,
        siteId: $siteId,
        email: 'reject@example.test',
        submittedAt: $submittedAt,
    ));

    $verifiedRequest = MarkPrivacyRequestVerifiedAction::run($requestForVerification, $verifiedAt);
    $rejectedRequest = RejectPrivacyRequestAction::run($requestForRejection, 'Unable to verify identity.', $rejectedAt);

    expect($verifiedRequest->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($verifiedRequest->verified_at?->equalTo($verifiedAt))->toBeTrue()
        ->and($verifiedRequest->fulfilled_at)->toBeNull()
        ->and($rejectedRequest->status)->toBe(PrivacyRequestStatus::Rejected)
        ->and($rejectedRequest->rejected_at?->equalTo($rejectedAt))->toBeTrue()
        ->and($rejectedRequest->rejection_reason)->toBe('Unable to verify identity.')
        ->and($rejectedRequest->fulfilled_at)->toBeNull();
});

it('applies active retention rules to expired privacy records', function (): void {
    request()->server->set('REMOTE_ADDR', '203.0.113.42');
    request()->headers->set('User-Agent', 'Privacy Center Test Browser');

    $siteId = $this->createPrivacyCenterSite();
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Retention Subject']);
    $now = Date::parse('2026-05-31 12:00:00', 'UTC');

    $oldConsent = RecordConsentAction::run(new ConsentRecordData(
        category: CookieCategory::Analytics,
        decision: ConsentDecision::Granted,
        siteId: $siteId,
        decidedAt: $now->copy()->subDays(45),
        evidence: ['surface' => 'old-banner'],
    ), $subject);
    $recentConsent = RecordConsentAction::run(new ConsentRecordData(
        category: CookieCategory::Marketing,
        decision: ConsentDecision::Granted,
        siteId: $siteId,
        decidedAt: $now->copy()->subDays(5),
        evidence: ['surface' => 'recent-banner'],
    ), $subject);
    CreateRetentionRuleAction::run(new RetentionRuleData(
        dataDomain: 'privacy-center',
        retentionDays: 30,
        siteId: $siteId,
        recordType: ConsentRecord::class,
        action: RetentionAction::Anonymize,
    ));

    $results = ApplyRetentionRulesAction::run($now);

    expect($results)->toHaveCount(1)
        ->and($results->first()?->matchedRecords)->toBe(1)
        ->and($results->first()?->affectedRecords)->toBe(1)
        ->and($oldConsent->refresh()->subject_type)->toBeNull()
        ->and($oldConsent->ip_hash)->toBeNull()
        ->and($oldConsent->evidence)->toBeNull()
        ->and($recentConsent->refresh()->subject_type)->toBe(PrivacyCenterTestSubject::class)
        ->and($recentConsent->evidence)->toBe(['surface' => 'recent-banner']);
});

it('runs active retention rules through the console command', function (): void {
    request()->server->set('REMOTE_ADDR', '203.0.113.42');
    request()->headers->set('User-Agent', 'Privacy Center Retention Command Test');

    $siteId = $this->createPrivacyCenterSite();
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Command Retention Subject']);
    $now = CarbonImmutable::parse('2026-05-31 12:00:00', 'UTC');

    CarbonImmutable::setTestNow($now);

    try {
        $oldConsent = RecordConsentAction::run(new ConsentRecordData(
            category: CookieCategory::Analytics,
            decision: ConsentDecision::Granted,
            siteId: $siteId,
            decidedAt: $now->subDays(45),
            evidence: ['surface' => 'old-banner'],
        ), $subject);
        RecordConsentAction::run(new ConsentRecordData(
            category: CookieCategory::Marketing,
            decision: ConsentDecision::Granted,
            siteId: $siteId,
            decidedAt: $now->subDays(5),
            evidence: ['surface' => 'recent-banner'],
        ), $subject);
        CreateRetentionRuleAction::run(new RetentionRuleData(
            dataDomain: 'privacy-center',
            retentionDays: 30,
            siteId: $siteId,
            recordType: ConsentRecord::class,
            action: RetentionAction::Anonymize,
        ));

        $exitCode = Artisan::call('privacy:apply-retention', ['--json' => true]);
        $rows = json_decode(Artisan::output(), associative: true, flags: JSON_THROW_ON_ERROR);

        expect($exitCode)->toBe(0)
            ->and($rows)->toBeArray()
            ->and($rows[0]['matched_records'] ?? null)->toBe(1)
            ->and($rows[0]['affected_records'] ?? null)->toBe(1)
            ->and($oldConsent->refresh()->subject_type)->toBeNull()
            ->and($oldConsent->ip_hash)->toBeNull()
            ->and($oldConsent->evidence)->toBeNull();
    } finally {
        CarbonImmutable::setTestNow();
    }
});

it('anonymizes expired policy acceptances and privacy requests, not just consent records', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Anonymize Coverage Subject']);
    $now = Date::parse('2026-05-31 12:00:00', 'UTC');

    $acceptance = RecordPolicyAcceptanceAction::run(new PolicyAcceptanceData(
        policyKey: 'terms',
        policyVersion: '1.0',
        siteId: $siteId,
        context: 'registration',
        acceptedAt: $now->copy()->subDays(400),
    ), $subject);

    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(
        type: PrivacyRequestType::Export,
        siteId: $siteId,
        email: 'anonymize-coverage@example.test',
        submittedAt: $now->copy()->subDays(400),
    ));
    // Retention leaves a request that is still being handled alone, so this one is already answered.
    $request->forceFill(['status' => PrivacyRequestStatus::Fulfilled])->save();

    CreateRetentionRuleAction::run(new RetentionRuleData(
        dataDomain: 'policy-acceptances',
        retentionDays: 365,
        siteId: $siteId,
        recordType: PolicyAcceptance::class,
        action: RetentionAction::Anonymize,
    ));
    CreateRetentionRuleAction::run(new RetentionRuleData(
        dataDomain: 'privacy-requests-anonymize',
        retentionDays: 365,
        siteId: $siteId,
        recordType: PrivacyRequest::class,
        action: RetentionAction::Anonymize,
    ));

    $results = ApplyRetentionRulesAction::run($now);

    expect($results)->toHaveCount(2)
        ->and($results->every(fn ($result): bool => $result->affectedRecords === 1))->toBeTrue()
        ->and($acceptance->refresh()->subject_type)->toBeNull()
        ->and($acceptance->context)->not->toBeNull()
        ->and($request->refresh()->requester_type)->toBeNull()
        ->and($request->email_hash)->toBeNull();
});

it('refuses to report success anonymizing a record type it has no anonymization logic for', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $now = Date::parse('2026-05-31 12:00:00', 'UTC');

    $untouchable = PrivacyCenterTestSubject::query()->create([
        'name' => 'Should Not Be Silently Reported As Anonymized',
        'created_at' => $now->copy()->subDays(400),
        'updated_at' => $now->copy()->subDays(400),
    ]);

    CreateRetentionRuleAction::run(new RetentionRuleData(
        dataDomain: 'unsupported-model',
        retentionDays: 30,
        recordType: PrivacyCenterTestSubject::class,
        action: RetentionAction::Anonymize,
    ));

    expect(fn () => ApplyRetentionRuleAction::run(RetentionRule::query()->firstOrFail(), $now))
        ->toThrow(
            LogicException::class,
            sprintf(
                "Cannot anonymize retention rule record type [%s]: anonymization is only implemented for %s, %s and %s. Fix the rule's record_type or extend %s to support this model.",
                PrivacyCenterTestSubject::class,
                ConsentRecord::class,
                PolicyAcceptance::class,
                PrivacyRequest::class,
                ApplyRetentionRuleAction::class,
            ),
        );

    expect($untouchable->refresh()->name)->toBe('Should Not Be Silently Reported As Anonymized');
});

it('marks expired privacy records for retention review without deleting them', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $now = Date::parse('2026-05-31 12:00:00', 'UTC');
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(
        type: PrivacyRequestType::Export,
        siteId: $siteId,
        email: 'review@example.test',
        submittedAt: $now->copy()->subDays(60),
    ));
    // Retention reviews answered requests only; one still being handled is held back.
    $request->forceFill(['status' => PrivacyRequestStatus::Fulfilled])->save();

    CreateRetentionRuleAction::run(new RetentionRuleData(
        dataDomain: 'privacy-requests',
        retentionDays: 30,
        siteId: $siteId,
        recordType: PrivacyRequest::class,
        action: RetentionAction::Review,
    ));

    ApplyRetentionRulesAction::run($now);

    $metadata = $request->refresh()->metadata;
    throw_unless(is_array($metadata), RuntimeException::class, 'Expected privacy request metadata.');
    $retentionReview = $metadata['retention_review'] ?? null;
    throw_unless(is_array($retentionReview), RuntimeException::class, 'Expected retention review metadata.');

    expect($retentionReview['data_domain'] ?? null)->toBe('privacy-requests')
        ->and($retentionReview['rule_id'] ?? null)->toBe(RetentionRule::query()->value('id'))
        ->and($retentionReview['marked_at'] ?? null)->toBeString()
        ->and(RetentionRule::query()->count())->toBe(1);
});

it('does not write back details erased while a retention review is running', function (): void {
    $record = static fn (string $note): ConsentRecord => ConsentRecord::query()->create([
        'category' => CookieCategory::Analytics,
        'decision' => ConsentDecision::Granted,
        'decided_at' => now()->subDays(60),
        'metadata' => ['note' => $note],
    ]);
    $first = $record('First person');
    $second = $record('Second person');
    $rule = CreateRetentionRuleAction::run(new RetentionRuleData(
        dataDomain: 'consent',
        retentionDays: 30,
        recordType: ConsentRecord::class,
        action: RetentionAction::Review,
    ));
    // Both records are read in one batch; the second person is erased while the first is being marked.
    ConsentRecord::updated(static function (ConsentRecord $updated) use ($first, $second): void {
        if ($updated->is($first)) {
            ConsentRecord::query()->whereKey($second->getKey())->update(['metadata' => null]);
        }
    });

    expect(ApplyRetentionRuleAction::run($rule)->affectedRecords)->toBe(2)
        ->and(array_keys((array) $first->refresh()->metadata))->toBe(['note', 'retention_review'])
        ->and(array_keys((array) $second->refresh()->metadata))->toBe(['retention_review']);
});

it('holds deletion before any eraser or privacy row changes when a contributor needs review', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Manual review']);
    $privacyRequest = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Delete), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($privacyRequest);
    $called = false;
    $registry = app(PrivacySubjectEraserRegistry::class);
    $registry->register('earlier-package', function (Model $subject) use (&$called): int {
        $called = true;

        return 1;
    });
    $registry->register('uncertain-package', static fn (Model $subject): int => 0, static fn (Model $subject): bool => true);
    $result = MarkPrivacyRequestFulfilledAction::run($privacyRequest);
    expect($result->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($result->fulfilled_at)->toBeNull()
        ->and($result->getAttribute('subject_id'))->toBe($subject->getKey())
        ->and($result->workflow_payload['requires_manual_review'] ?? null)->toBeTrue()
        ->and($result->workflow_payload['review_contributor'] ?? null)->toBe('uncertain-package')
        ->and($called)->toBeFalse();
    ResolvePrivacyReviewCandidateAction::run(
        PrivacyReviewCandidate::query()->sole(),
        PrivacyReviewResolution::Unrelated,
        $subject,
        'CASE-123',
    );
    $registry->register('uncertain-package', static fn (Model $subject): int => 0);
    expect(MarkPrivacyRequestFulfilledAction::run($result)->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($called)->toBeTrue();
});

it('holds incomplete access and export responses pending manual review', function (PrivacyRequestType $type): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Incomplete export']);
    $privacyRequest = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: $type), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($privacyRequest);
    $registry = app(PrivacySubjectExporterRegistry::class);
    $registry->register('uncertain-package', static fn (Model $subject): array => ['status' => 'incomplete', 'requires_manual_review' => true]);
    $export = BuildPrivacyExportAction::run($subject);
    $pending = MarkPrivacyRequestFulfilledAction::run($privacyRequest);
    expect($export->isComplete())->toBeFalse()
        ->and($pending->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($pending->fulfilled_at)->toBeNull()
        ->and($pending->workflow_payload['requires_manual_review'] ?? null)->toBeTrue();
    $registry->register('uncertain-package', static fn (Model $subject): array => []);
    $fulfilled = MarkPrivacyRequestFulfilledAction::run($pending);
    expect(BuildPrivacyExportAction::run($subject)->isComplete())->toBeTrue()
        ->and($fulfilled->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($fulfilled->workflow_payload)->toBeNull();
})->with([PrivacyRequestType::Access, PrivacyRequestType::Export]);

it('warns operators instead of announcing fulfilment when the contributor holds a request', function (): void {
    app()->register(NotificationsServiceProvider::class);
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Pending admin request']);
    $privacyRequest = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Delete), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($privacyRequest);
    app(PrivacySubjectEraserRegistry::class)->register('uncertain-package', static fn (Model $subject): int => 0, static fn (Model $subject): bool => true);
    PrivacyRequestResource::markFulfilledAction()->record($privacyRequest)->call();
    expect($privacyRequest->refresh()->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($privacyRequest->fulfilled_at)->toBeNull();
    $mailbox = app(NotificationMailbox::class);
    $mailbox->flush();
    $notifications = $mailbox->pull();
    expect($notifications)->toHaveCount(1)
        ->and(data_get($notifications, '0.status'))->toBe('warning')
        ->and(data_get($notifications, '0.title'))->toBe(__('capell-privacy-center::privacy.admin.messages.privacy_request_manual_review'));
});

it('anonymises cancelled privacy requests, which keep an email hash and metadata otherwise', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $now = Date::parse('2026-05-31 12:00:00', 'UTC');
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(
        type: PrivacyRequestType::Export,
        siteId: $siteId,
        email: 'cancelled@example.test',
        submittedAt: $now->copy()->subDays(400),
    ));
    $request->forceFill(['status' => PrivacyRequestStatus::Cancelled, 'metadata' => ['note' => 'x']])->save();

    CreateRetentionRuleAction::run(new RetentionRuleData(
        dataDomain: 'privacy-requests',
        retentionDays: 365,
        siteId: $siteId,
        recordType: PrivacyRequest::class,
        action: RetentionAction::Anonymize,
    ));

    $results = ApplyRetentionRulesAction::run($now);

    expect($results->first()?->affectedRecords)->toBe(1)
        ->and($request->refresh()->email_hash)->toBeNull()
        ->and($request->metadata)->toBeNull();
});

it('does not re-select, re-save or re-count records a rule already anonymised or marked', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Repeat run']);
    $now = Date::parse('2026-05-31 12:00:00', 'UTC');
    ConsentRecord::query()->create([
        'site_id' => $siteId, 'category' => CookieCategory::Analytics, 'decision' => ConsentDecision::Granted, 'decided_at' => $now->copy()->subDays(90),
        'subject_type' => PrivacyCenterTestSubject::class, 'subject_id' => $subject->getKey(),
    ]);
    $anonymise = RetentionRule::query()->create([
        'site_id' => $siteId, 'data_domain' => 'consent', 'record_type' => ConsentRecord::class,
        'retention_days' => 30, 'action' => RetentionAction::Anonymize, 'is_active' => true,
    ]);

    $first = ApplyRetentionRuleAction::run($anonymise, $now);
    $saves = 0;
    ConsentRecord::saving(static function () use (&$saves): void {
        $saves++;
    });
    $second = ApplyRetentionRuleAction::run($anonymise, $now);

    expect($first->affectedRecords)->toBe(1)
        ->and($second->matchedRecords)->toBe(0)
        ->and($second->affectedRecords)->toBe(0)
        ->and($saves)->toBe(0);

    $review = RetentionRule::query()->create([
        'site_id' => $siteId, 'data_domain' => 'consent-review', 'record_type' => ConsentRecord::class,
        'retention_days' => 30, 'action' => RetentionAction::Review, 'is_active' => true,
    ]);
    $marked = ApplyRetentionRuleAction::run($review, $now);
    $markedAtOf = static function (): string {
        $metadata = ConsentRecord::query()->firstOrFail()->metadata;
        $review = is_array($metadata) ? ($metadata['retention_review'] ?? null) : null;

        return is_array($review) && is_string($review['marked_at'] ?? null) ? $review['marked_at'] : '';
    };
    $markedAt = $markedAtOf();
    $this->travel(5)->minutes();
    $again = ApplyRetentionRuleAction::run($review, $now);

    expect($marked->affectedRecords)->toBe(1)
        ->and($again->matchedRecords)->toBe(0)
        ->and($markedAtOf())->toBe($markedAt);
});

it('carries on past a failing retention rule, still clears contacts, reports it and fails the command', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Bad rule neighbour']);
    $now = CarbonImmutable::parse('2026-05-31 12:00:00', 'UTC');
    CarbonImmutable::setTestNow($now);

    try {
        $old = ConsentRecord::query()->create([
            'site_id' => $siteId, 'category' => CookieCategory::Analytics, 'decision' => ConsentDecision::Granted, 'decided_at' => $now->subDays(90),
            'subject_type' => PrivacyCenterTestSubject::class, 'subject_id' => $subject->getKey(),
        ]);
        $bad = RetentionRule::query()->create([
            'site_id' => $siteId, 'data_domain' => 'broken', 'record_type' => PrivacyCenterTestSubject::class,
            'retention_days' => 30, 'action' => RetentionAction::Anonymize, 'is_active' => true,
        ]);
        RetentionRule::query()->create([
            'site_id' => $siteId, 'data_domain' => 'consent', 'record_type' => ConsentRecord::class,
            'retention_days' => 30, 'action' => RetentionAction::Anonymize, 'is_active' => true,
        ]);
        $cancelled = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Export, siteId: $siteId, email: 'contact@example.test'));
        $cancelled->forceFill(['status' => PrivacyRequestStatus::Cancelled, 'updated_at' => $now->subDays(400)])->saveQuietly();

        $results = ApplyRetentionRulesAction::run($now);
        $exit = Artisan::call('privacy:apply-retention', ['--json' => true]);
        $rows = json_decode(Artisan::output(), associative: true, flags: JSON_THROW_ON_ERROR);
        $firstRow = is_array($rows) && is_array($rows[0] ?? null) ? $rows[0] : [];

        expect($results)->toHaveCount(2)
            ->and($results->first()?->ruleId)->toBe($bad->getKey())
            ->and($results->first()?->failure)->toContain('Cannot anonymize')
            ->and($results->last()?->failure)->toBeNull()
            ->and($old->refresh()->subject_type)->toBeNull()
            ->and($exit)->toBe(1)
            ->and($firstRow['failure'] ?? null)->toContain('Cannot anonymize')
            ->and($cancelled->refresh()->requester_email)->toBeNull();
    } finally {
        CarbonImmutable::setTestNow();
    }
});
