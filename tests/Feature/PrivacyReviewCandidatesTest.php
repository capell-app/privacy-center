<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\PrivacyCenter\Actions\BuildPrivacyExportAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestFulfilledAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestVerifiedAction;
use Capell\PrivacyCenter\Actions\OpenPrivacyRequestAction;
use Capell\PrivacyCenter\Actions\RecordPrivacyReviewDeliveryAction;
use Capell\PrivacyCenter\Actions\RegisterPrivacyReviewCandidatesAction;
use Capell\PrivacyCenter\Actions\ResolvePrivacyReviewCandidateAction;
use Capell\PrivacyCenter\Data\PrivacyRequestData;
use Capell\PrivacyCenter\Data\PrivacyReviewCandidateData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Exceptions\PrivacyManualReviewRequiredException;
use Capell\PrivacyCenter\Health\PrivacyCenterHealthCheck;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Models\PrivacyReviewDelivery;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Capell\PrivacyCenter\Tests\Fixtures\PrivacyCenterTestSubject;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

require_once dirname(__DIR__) . '/autoload.php';

uses(PrivacyCenterTestCase::class);

it('keeps review held for a stored subject that no longer resolves', function (PrivacyRequestType $type): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Removed subject']);
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: $type), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    app(PrivacySubjectEraserRegistry::class)->register('legacy', static fn (Model $subject): int => 0, static fn (Model $subject): bool => true);
    expect(MarkPrivacyRequestFulfilledAction::run($request)->status)->toBe(PrivacyRequestStatus::Processing);
    $subject->delete();
    $request->refresh();
    expect($request->subject)->toBeNull();

    $result = MarkPrivacyRequestFulfilledAction::run($request);

    expect($result->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($result->fulfilled_at)->toBeNull()
        ->and($result->workflow_payload['requires_manual_review'] ?? false)->toBeTrue()
        ->and($result->workflow_payload['review_contributor'] ?? null)->toBe('legacy')
        ->and(PrivacyReviewCandidate::query()->where('subject_type', $request->subject_type)
            ->where('subject_id', $request->subject_id)->whereNull('resolved_at')->count())->toBe(1);
})->with([PrivacyRequestType::Access, PrivacyRequestType::Export]);

it('keeps a detected review hold after its contributor stops reporting it', function (PrivacyRequestType $type): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Mailbox changed']);
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: $type), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    $registry = app(PrivacySubjectEraserRegistry::class);
    $registry->register('test-package', static fn (Model $subject): int => 0, static fn (Model $subject): bool => true);
    expect(MarkPrivacyRequestFulfilledAction::run($request)->status)->toBe(PrivacyRequestStatus::Processing);

    $registry->register('test-package', static fn (Model $subject): int => 0);

    expect(MarkPrivacyRequestFulfilledAction::run($request)->status)->toBe(PrivacyRequestStatus::Processing)
        ->and(BuildPrivacyExportAction::run($subject)->isComplete())->toBeFalse();
})->with([PrivacyRequestType::Delete, PrivacyRequestType::Access, PrivacyRequestType::Export]);

it('persists every contributor before holding erasure and changes only last seen on redetection', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Multiple candidates']);
    $siteId = $this->createPrivacyCenterSite();
    $registry = app(PrivacySubjectEraserRegistry::class);
    $registry->register('first', static fn (Model $subject): int => 0, static fn (Model $subject): bool => true);
    $registry->register('second', static fn (Model $subject): int => 0, static fn (Model $subject): array => [
        new PrivacyReviewCandidateData('second', 'order', 42, 'email_match', $siteId),
    ], honoursRetainedScopes: true);
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Delete), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    expect(MarkPrivacyRequestFulfilledAction::run($request)->status)->toBe(PrivacyRequestStatus::Processing)
        ->and(PrivacyReviewCandidate::query()->count())->toBe(2);
    $candidate = PrivacyReviewCandidate::query()->where('contributor', 'second')->sole();
    $resolved = ResolvePrivacyReviewCandidateAction::run(
        $candidate,
        PrivacyReviewResolution::Retain,
        $subject,
        'CASE-42',
    );
    $attributes = $resolved->getAttributes();
    $this->travel(2)->hours();
    $registry->unresolvedCandidates($subject);
    $after = $resolved->refresh()->getAttributes();
    expect($after['last_seen_at'])->not->toBe($attributes['last_seen_at']);
    unset($attributes['last_seen_at'], $after['last_seen_at']);
    expect($after)->toBe($attributes)
        ->and($registry->resolvedCandidates($subject, 'second', PrivacyReviewResolution::Retain)->modelKeys())->toBe([$resolved->id])
        ->and(PrivacyReviewCandidate::query()->count())->toBe(2);
});

it('fulfils a request with a still detected resolved candidate and records only its resolution identifiers', function (PrivacyRequestType $type): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Resolved review']);
    $registry = app(PrivacySubjectEraserRegistry::class);
    $called = false;
    $registry->register('test-package', function (Model $subject) use (&$called): int {
        $called = true;

        return 0;
    }, static fn (Model $subject): bool => true);
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: $type), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    expect(MarkPrivacyRequestFulfilledAction::run($request)->status)->toBe(PrivacyRequestStatus::Processing);
    $candidate = PrivacyReviewCandidate::query()->sole();
    expect($candidate->candidate_type)->toBe('unscoped')->and($candidate->candidate_id)->toBe(0);
    $resolution = PrivacyReviewResolution::Unrelated;
    if ($type === PrivacyRequestType::Delete) {
        ResolvePrivacyReviewCandidateAction::run($candidate, $resolution, $subject, 'CASE-123');
    } else {
        RecordPrivacyReviewDeliveryAction::run($candidate, $request, $subject, 'CASE-123');
    }
    $fulfilled = MarkPrivacyRequestFulfilledAction::run($request);
    expect($fulfilled->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($fulfilled->workflow_payload['review_resolutions'] ?? null)->toBe($type === PrivacyRequestType::Delete ? [['id' => $candidate->id, 'resolution' => $resolution->value]] : null)
        ->and($fulfilled->workflow_payload)->not->toHaveKeys(['requires_manual_review', 'review_contributor'])
        ->and(BuildPrivacyExportAction::run($subject, 'export', $request->id)->isComplete())->toBe($type === PrivacyRequestType::Delete)
        ->and($called)->toBe($type === PrivacyRequestType::Delete);
})->with([PrivacyRequestType::Delete, PrivacyRequestType::Access, PrivacyRequestType::Export]);

it('refuses repeat resolution and unsupported unscoped dispositions', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Resolver']);
    RegisterPrivacyReviewCandidatesAction::run($subject, [
        new PrivacyReviewCandidateData('legacy', 'unscoped', 0, 'unscoped'),
    ]);
    $candidate = PrivacyReviewCandidate::query()->sole();
    foreach ([PrivacyReviewResolution::Retain, PrivacyReviewResolution::Linked] as $resolution) {
        expect(fn () => ResolvePrivacyReviewCandidateAction::run(
            $candidate,
            $resolution,
            $subject,
            'CASE-123',
            $resolution === PrivacyReviewResolution::Linked ? 'link' : 'console',
        ))->toThrow(InvalidArgumentException::class);
    }
    ResolvePrivacyReviewCandidateAction::run(
        $candidate,
        PrivacyReviewResolution::Unrelated,
        $subject,
        'CASE-123',
    );
    expect(fn () => ResolvePrivacyReviewCandidateAction::run(
        $candidate,
        PrivacyReviewResolution::Unrelated,
        $subject,
        'CASE-456',
    ))->toThrow(LogicException::class);
    expect($candidate->refresh()->resolution)->toBe(PrivacyReviewResolution::Unrelated)
        ->and($candidate->resolver?->is($subject))->toBeTrue()
        ->and($candidate->resolution_note)->toBe('CASE-123');
});

it('lists scoped identifiers and requires explicit confirmation and a valid operator to resolve', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Never list this content']);
    config(['auth.providers.users.model' => PrivacyCenterTestSubject::class]);
    RegisterPrivacyReviewCandidatesAction::run($subject, [
        new PrivacyReviewCandidateData('legacy', 'unscoped', 0, 'unscoped'),
    ]);
    $candidate = PrivacyReviewCandidate::query()->sole();
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    $this->runPrivacyReviewCommand('privacy:review-candidates', ['--request' => $request->getKey(), '--unresolved' => true])
        ->expectsOutputToContain('legacy')->doesntExpectOutputToContain('Never list this content')->assertExitCode(0);
    $this->runPrivacyReviewCommand('privacy:review-candidates', ['--subject-type' => $subject::class])->assertExitCode(1);
    $arguments = ['candidate' => $candidate->id, '--resolution' => 'delivered', '--request' => $request->id, '--note' => 'CASE-123', '--operator' => $subject->getKey()];
    $this->runPrivacyReviewCommand('privacy:review-resolve', $arguments)->expectsOutputToContain('Dry run')->assertExitCode(0);
    expect($candidate->refresh()->resolved_at)->toBeNull();
    foreach ([['--resolution' => 'linked'], ['--resolution' => 'retain'], ['--note' => 'Private message content'], ['--operator' => '999999']] as $invalid) {
        $this->runPrivacyReviewCommand('privacy:review-resolve', array_replace($arguments, $invalid, ['--confirm' => true]))->assertExitCode(1);
        expect($candidate->refresh()->resolved_at)->toBeNull();
    }
    $this->runPrivacyReviewCommand('privacy:review-resolve', $arguments + ['--confirm' => true])->assertExitCode(0);
    expect($candidate->refresh()->resolved_at)->toBeNull()
        ->and(PrivacyReviewDelivery::query()->sole()->privacy_request_id)->toBe($request->id);
    $this->runPrivacyReviewCommand('privacy:review-resolve', $arguments + ['--confirm' => true])->assertExitCode(1);
    $this->runPrivacyReviewCommand('privacy:review-candidates', ['--subject-type' => $subject::class, '--subject-id' => $subject->getKey(), '--unresolved' => true])
        ->expectsTable(['ID', 'Contributor', 'Reason', 'Candidate type', 'Candidate ID', 'Resolution', 'Blocked operations', 'Deliveries'], [[
            $candidate->id, 'legacy', 'unscoped', 'unscoped', 0, null, 'delete, access, export',
            '#' . PrivacyReviewDelivery::query()->sole()->id . ' request:' . $request->id . ' ' . PrivacyReviewDelivery::query()->sole()->delivered_at->toIso8601String(),
        ]])->assertExitCode(0);
});

it('supports guarded migration up down up and reports a missing review table in health checks', function (): void {
    $migration = require dirname(__DIR__, 2) . '/database/migrations/2026_10_21_000001_create_privacy_review_candidates_table.php';
    $migration->up();
    $check = new PrivacyCenterHealthCheck;
    expect($check->storageTablesCheck()->passed)->toBeTrue()
        ->and($check->unregisteredMorphAliases())->toBe([]);
    $migration->down();
    expect($check->missingTables())->toContain('privacy_review_candidates')
        ->and($check->storageTablesCheck()->passed)->toBeFalse();
    $migration->down();
    $migration->up();
    expect($check->storageTablesCheck()->passed)->toBeTrue();
});

it('records scoped linking and retention decisions without leaking notes to the notice log', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Scoped review']);
    app(PrivacySubjectEraserRegistry::class)->register('scoped', static fn (Model $subject): int => 0, honoursRetainedScopes: true);
    RegisterPrivacyReviewCandidatesAction::run($subject, [
        new PrivacyReviewCandidateData('scoped', 'order', 1, 'email_match'),
        new PrivacyReviewCandidateData('scoped', 'order', 2, 'foreign_descendant'),
    ]);
    $linked = PrivacyReviewCandidate::query()->where('candidate_id', 1)->sole();
    $retained = PrivacyReviewCandidate::query()->where('candidate_id', 2)->sole();
    expect(fn () => ResolvePrivacyReviewCandidateAction::run($linked, PrivacyReviewResolution::Linked, $subject, 'CASE-1'))
        ->toThrow(InvalidArgumentException::class);
    foreach ([[$linked, 'linked'], [$retained, 'retain']] as [$candidate, $resolution]) {
        Log::shouldReceive('notice')->once()->with('Privacy review candidate resolved.', [
            'candidate_id' => $candidate->id,
            'subject_id' => $subject->getKey(),
            'resolver_id' => $subject->getKey(),
            'resolution' => $resolution,
        ]);
    }
    ResolvePrivacyReviewCandidateAction::run($linked, PrivacyReviewResolution::Linked, $subject, 'CASE-1', 'link');
    ResolvePrivacyReviewCandidateAction::run($retained, PrivacyReviewResolution::Retain, $subject, 'CASE-2');
    $registry = app(PrivacySubjectEraserRegistry::class);
    expect($linked->refresh()->resolved_via)->toBe('link')
        ->and($registry->resolvedCandidates($subject, 'scoped', PrivacyReviewResolution::Retain)->modelKeys())->toBe([$retained->id])
        ->and($registry->resolvedCandidates($subject, 'other', PrivacyReviewResolution::Retain))->toBeEmpty();
});

it('lets the linking workflow resolve other subjects candidates as unrelated but never retain or delivered', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Link workflow']);
    RegisterPrivacyReviewCandidatesAction::run($subject, [
        new PrivacyReviewCandidateData('scoped', 'order', 11, 'email_match'),
        new PrivacyReviewCandidateData('scoped', 'order', 12, 'email_match'),
        new PrivacyReviewCandidateData('scoped', 'order', 13, 'email_match'),
    ]);
    $unrelated = PrivacyReviewCandidate::query()->where('candidate_id', 11)->sole();
    $retain = PrivacyReviewCandidate::query()->where('candidate_id', 12)->sole();
    $delivered = PrivacyReviewCandidate::query()->where('candidate_id', 13)->sole();

    expect(fn () => ResolvePrivacyReviewCandidateAction::run($retain, PrivacyReviewResolution::Retain, $subject, 'CASE-3', 'link'))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => ResolvePrivacyReviewCandidateAction::run($delivered, PrivacyReviewResolution::Delivered, $subject, 'CASE-4', 'link'))
        ->toThrow(InvalidArgumentException::class);

    ResolvePrivacyReviewCandidateAction::run($unrelated, PrivacyReviewResolution::Unrelated, $subject, 'CASE-5', 'link');

    expect($unrelated->refresh()->resolution)->toBe(PrivacyReviewResolution::Unrelated)
        ->and($unrelated->resolved_via)->toBe('link')
        ->and($retain->refresh()->resolved_at)->toBeNull()
        ->and($delivered->refresh()->resolved_at)->toBeNull();
});

it('rejects contributor scope mismatches and invalid candidate identities', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Validate scope']);
    $registry = app(PrivacySubjectEraserRegistry::class);
    $registry->register('first', static fn (Model $subject): int => 0, static fn (Model $subject): array => [
        new PrivacyReviewCandidateData('other', 'order', 1, 'email_match'),
    ]);
    expect(fn () => $registry->assertReady($subject))->toThrow(InvalidArgumentException::class)
        ->and(PrivacyReviewCandidate::query()->count())->toBe(0);
    expect(fn () => new PrivacyReviewCandidateData('first', 'order', 0, 'email_match'))->toThrow(InvalidArgumentException::class);
    expect(fn () => RegisterPrivacyReviewCandidatesAction::run(new PrivacyCenterTestSubject, []))->toThrow(InvalidArgumentException::class);
});

it('preserves legacy registry behaviour without an installed privacy center or its storage', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Optional consumer']);
    $migration = require dirname(__DIR__, 2) . '/database/migrations/2026_10_21_000001_create_privacy_review_candidates_table.php';
    $migration->down();
    CapellCore::forcePackageInstalled('capell-app/privacy-center', false);
    $registry = new PrivacySubjectEraserRegistry;
    $registry->register('plain', static fn (Model $subject): int => 2);
    expect($registry->anonymize($subject))->toBe(2);
    $registry->register('legacy', static fn (Model $subject): int => 0, static fn (Model $subject): bool => true);
    expect(fn () => $registry->anonymize($subject))->toThrow(PrivacyManualReviewRequiredException::class);
    $registry->register('legacy', static fn (Model $subject): int => 0, static fn (Model $subject): bool => false);
    expect($registry->anonymize($subject))->toBe(2)
        ->and($registry->resolvedCandidates($subject, 'legacy', PrivacyReviewResolution::Retain))->toBeEmpty();
    CapellCore::forcePackageInstalled('capell-app/privacy-center');
    expect(fn () => $registry->assertReady($subject))->toThrow(QueryException::class);
    $migration->up();
});

it('persists a candidate first detected inside a rolled back erasure transaction', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Late detection']);
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Delete), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    $checks = 0;
    app(PrivacySubjectEraserRegistry::class)->register('late', static fn (Model $subject): int => 0, function (Model $subject) use (&$checks): bool {
        $checks++;

        return $checks === 2;
    });
    expect(MarkPrivacyRequestFulfilledAction::run($request)->status)->toBe(PrivacyRequestStatus::Processing)
        ->and(PrivacyReviewCandidate::query()->where('contributor', 'late')->count())->toBe(1);
    expect(MarkPrivacyRequestFulfilledAction::run($request)->status)->toBe(PrivacyRequestStatus::Processing);
});

it('releases only operations satisfied by the audited disposition', function (PrivacyReviewResolution $resolution, string $operation, bool $ready): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Operation scope']);
    $registry = app(PrivacySubjectEraserRegistry::class);
    $registry->register('scoped', static fn (Model $subject): int => 0, honoursRetainedScopes: true);
    RegisterPrivacyReviewCandidatesAction::run($subject, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    $candidate = PrivacyReviewCandidate::query()->sole();
    ResolvePrivacyReviewCandidateAction::run($candidate, $resolution, $subject, 'CASE-7', $resolution === PrivacyReviewResolution::Linked ? 'link' : 'console');

    expect($registry->unresolvedCandidates($subject, $operation)->isEmpty())->toBe($ready)
        ->and(BuildPrivacyExportAction::run($subject, $operation)->isComplete())->toBe($ready);
    if ($ready) {
        $registry->assertReady($subject, $operation);
    } else {
        expect(fn () => $registry->assertReady($subject, $operation))->toThrow(PrivacyManualReviewRequiredException::class);
    }
})->with([
    [PrivacyReviewResolution::Erased, 'delete', true],
    [PrivacyReviewResolution::Erased, 'access', true],
    [PrivacyReviewResolution::Erased, 'export', true],
    [PrivacyReviewResolution::Retain, 'delete', true],
    [PrivacyReviewResolution::Retain, 'access', false],
    [PrivacyReviewResolution::Retain, 'export', false],
    [PrivacyReviewResolution::Linked, 'delete', true],
    [PrivacyReviewResolution::Linked, 'access', true],
    [PrivacyReviewResolution::Linked, 'export', true],
    [PrivacyReviewResolution::Unrelated, 'delete', true],
    [PrivacyReviewResolution::Unrelated, 'access', true],
    [PrivacyReviewResolution::Unrelated, 'export', true],
]);

it('holds retained scopes again when their contributor no longer declares support', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Retention support removed']);
    $registry = app(PrivacySubjectEraserRegistry::class);
    $registry->register('scoped', static fn (Model $subject): int => 0, honoursRetainedScopes: true);
    RegisterPrivacyReviewCandidatesAction::run($subject, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    $candidate = PrivacyReviewCandidate::query()->sole();
    ResolvePrivacyReviewCandidateAction::run($candidate, PrivacyReviewResolution::Retain, $subject, 'CASE-7');
    expect($registry->unresolvedCandidates($subject))->toBeEmpty();
    $registry->register('scoped', static fn (Model $subject): int => 0);

    expect($registry->unresolvedCandidates($subject)->modelKeys())->toBe([$candidate->id])
        ->and(fn () => $registry->anonymize($subject))->toThrow(PrivacyManualReviewRequiredException::class);
});

it('defaults one argument exports to export readiness for retained scopes', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Retained export']);
    app(PrivacySubjectEraserRegistry::class)->register('scoped', static fn (Model $subject): int => 0, honoursRetainedScopes: true);
    RegisterPrivacyReviewCandidatesAction::run($subject, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    ResolvePrivacyReviewCandidateAction::run(PrivacyReviewCandidate::query()->sole(), PrivacyReviewResolution::Retain, $subject, 'CASE-7');
    expect(BuildPrivacyExportAction::run($subject)->isComplete())->toBeFalse();
});

it('allows retention followed by delivery for a later Access without replacing retention', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Retained access']);
    app(PrivacySubjectEraserRegistry::class)->register('scoped', static fn (Model $subject): int => 0, honoursRetainedScopes: true);
    RegisterPrivacyReviewCandidatesAction::run($subject, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    $candidate = PrivacyReviewCandidate::query()->sole();
    ResolvePrivacyReviewCandidateAction::run($candidate, PrivacyReviewResolution::Retain, $subject, 'CASE-RETAIN');
    $access = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($access);
    expect(MarkPrivacyRequestFulfilledAction::run($access)->status)->toBe(PrivacyRequestStatus::Processing);
    RecordPrivacyReviewDeliveryAction::run($candidate, $access, $subject, 'CASE-DELIVERY');
    expect(MarkPrivacyRequestFulfilledAction::run($access)->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($candidate->refresh()->resolution)->toBe(PrivacyReviewResolution::Retain)
        ->and($candidate->resolution_note)->toBe('CASE-RETAIN');
});

it('records request-bound deliveries once without making a durable decision', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Delivery subject']);
    $operator = PrivacyCenterTestSubject::query()->create(['name' => 'Delivery operator']);
    RegisterPrivacyReviewCandidatesAction::run($subject, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    $candidate = PrivacyReviewCandidate::query()->sole();
    $access = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($access);
    $later = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($later);
    Log::shouldReceive('notice')->once()->with('Privacy review delivery recorded.', [
        'candidate_id' => $candidate->id, 'privacy_request_id' => $access->id,
        'subject_id' => $subject->getKey(), 'resolver_id' => $operator->getKey(),
    ]);
    $delivery = RecordPrivacyReviewDeliveryAction::run($candidate, $access, $operator, 'CASE-DELIVERY');
    $registry = app(PrivacySubjectEraserRegistry::class);
    expect($candidate->refresh()->resolution)->toBeNull()
        ->and($delivery->resolver?->is($operator))->toBeTrue()
        ->and($delivery->case_reference)->toBe('CASE-DELIVERY')
        ->and($delivery->request_reference)->toBe($access->reference)
        ->and($delivery->subject_type)->toBe($access->subject_type)
        ->and((string) $delivery->subject_id)->toBe((string) $access->subject_id)
        ->and($delivery->operation)->toBe('access')
        ->and($delivery->consumed_at)->toBeNull()
        ->and($registry->unresolvedCandidates($subject, 'access', $access->id))->toBeEmpty()
        ->and($registry->unresolvedCandidates($subject, 'access', $later->id)->modelKeys())->toBe([$candidate->id])
        ->and($registry->unresolvedCandidates($subject, 'access')->modelKeys())->toBe([$candidate->id])
        ->and($registry->unresolvedCandidatesForSubject($subject::class, $subject->id, 'access', $access->id))->toBeEmpty()
        ->and($registry->unresolvedCandidates($subject, 'delete', $access->id)->modelKeys())->toBe([$candidate->id])
        ->and(fn () => RecordPrivacyReviewDeliveryAction::run($candidate, $access, $operator, 'CASE-REPEAT'))->toThrow(LogicException::class);
    $registry->assertReady($subject, 'access', $access->id);
    expect(fn () => $registry->assertReady($subject, 'access'))->toThrow(PrivacyManualReviewRequiredException::class)
        ->and(fn () => $registry->assertReady($subject, 'delete', $access->id))->toThrow(PrivacyManualReviewRequiredException::class);
});

it('refuses invalid delivery evidence without changing the candidate or writing delivery rows', function (string $invalid): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Delivery subject']);
    $other = PrivacyCenterTestSubject::query()->create(['name' => 'Other subject']);
    RegisterPrivacyReviewCandidatesAction::run($subject, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    $candidate = PrivacyReviewCandidate::query()->sole();
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: $invalid === 'delete' ? PrivacyRequestType::Delete : PrivacyRequestType::Export), subject: $invalid === 'other subject' ? $other : $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    if ($invalid === 'missing subject') {
        $request->forceFill(['subject_type' => null, 'subject_id' => null])->save();
    }
    $note = match ($invalid) {
        'email' => 'private@example.test',
        'newline' => "CASE-1\nprivate",
        'too long' => str_repeat('a', 501),
        default => 'CASE-1',
    };
    $resolver = $invalid === 'unsaved operator' ? new PrivacyCenterTestSubject : $other;
    expect(fn () => RecordPrivacyReviewDeliveryAction::run($candidate, $request, $resolver, $note))->toThrow(InvalidArgumentException::class)
        ->and(PrivacyReviewDelivery::query()->count())->toBe(0)
        ->and($candidate->refresh()->resolved_at)->toBeNull();
})->with(['delete', 'other subject', 'missing subject', 'email', 'newline', 'too long', 'unsaved operator']);

it('keeps historical unbound delivery decisions visible and fails closed for every operation', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Historical subject']);
    RegisterPrivacyReviewCandidatesAction::run($subject, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    $candidate = PrivacyReviewCandidate::query()->sole();
    $candidate->forceFill(['resolution' => 'delivered', 'resolved_at' => now(), 'resolver_type' => $subject::class, 'resolver_id' => $subject->id, 'resolution_note' => 'CASE-OLD'])->save();
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Export), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    $migration = require dirname(__DIR__, 2) . '/database/migrations/2026_10_21_000002_create_privacy_review_deliveries_table.php';
    $migration->down();
    $migration->down();
    expect((new PrivacyCenterHealthCheck)->missingTables())->toContain('privacy_review_deliveries');
    $migration->up();
    $migration->up();
    $registry = app(PrivacySubjectEraserRegistry::class);
    expect($registry->blockedOperations($candidate->refresh(), $request->id))->toBe(['delete', 'access', 'export'])
        ->and(PrivacyReviewDelivery::query()->count())->toBe(0)
        ->and(MarkPrivacyRequestFulfilledAction::run($request)->status)->toBe(PrivacyRequestStatus::Processing);
    foreach (['--unresolved', '--all'] as $mode) {
        $this->runPrivacyReviewCommand('privacy:review-candidates', [$mode => true])
            ->expectsTable(['ID', 'Contributor', 'Reason', 'Candidate type', 'Candidate ID', 'Resolution', 'Blocked operations', 'Deliveries'], [[
                $candidate->id, 'scoped', 'email_match', 'order', 7, 'delivered', 'delete, access, export', '',
            ]])->assertExitCode(0);
    }
    expect(fn () => ResolvePrivacyReviewCandidateAction::run($candidate, PrivacyReviewResolution::Delivered, $subject, 'CASE-NEW'))->toThrow(InvalidArgumentException::class);
});

it('enforces unconsumed delivery uniqueness through the Action and cascades candidate deliveries', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Delivery constraints']);
    RegisterPrivacyReviewCandidatesAction::run($subject, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    $candidate = PrivacyReviewCandidate::query()->sole();
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Export), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    $delivery = RecordPrivacyReviewDeliveryAction::run($candidate, $request, $subject, 'CASE-1');
    expect(fn () => RecordPrivacyReviewDeliveryAction::run($candidate, $request, $subject, 'CASE-DUPLICATE'))->toThrow(LogicException::class)
        ->and($delivery->refresh()->consumed_at)->toBeNull()
        ->and(PrivacyReviewDelivery::query()->count())->toBe(1);
    $candidate->delete();
    expect(PrivacyReviewDelivery::query()->count())->toBe(0);
});

it('rejects delivery credit after the live request identity or scope changes', function (string $change): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Original subject']);
    $other = PrivacyCenterTestSubject::query()->create(['name' => 'Other subject']);
    RegisterPrivacyReviewCandidatesAction::run($subject, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    $candidate = PrivacyReviewCandidate::query()->sole();
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Export), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    RecordPrivacyReviewDeliveryAction::run($candidate, $request, $subject, 'CASE-ORIGINAL');
    expect(BuildPrivacyExportAction::run($subject, 'export', $request->id)->isComplete())->toBeTrue();
    $attributes = $request->getAttributes();
    match ($change) {
        'deleted', 'reused id' => $request->delete(),
        'subject id' => $request->forceFill(['subject_id' => $other->id])->save(),
        'subject type' => $request->forceFill(['subject_type' => 'different-subject'])->save(),
        'type' => $request->forceFill(['type' => PrivacyRequestType::Access])->save(),
        default => throw new LogicException('Unknown identity change.'),
    };
    if ($change === 'reused id') {
        $attributes['reference'] = (string) Str::ulid();
        $attributes['status'] = PrivacyRequestStatus::Processing->value;
        DB::table($request->getTable())->insert($attributes);
    }

    expect(BuildPrivacyExportAction::run($subject, 'export', $request->id)->isComplete())->toBeFalse()
        ->and(BuildPrivacyExportAction::run($subject, 'access', $request->id)->isComplete())->toBeFalse()
        ->and(app(PrivacySubjectEraserRegistry::class)->unresolvedCandidates($subject, 'export', $request->id)->modelKeys())->toBe([$candidate->id])
        ->and(PrivacyReviewDelivery::query()->count())->toBe(1);
    if ($change === 'reused id') {
        expect(MarkPrivacyRequestFulfilledAction::run(PrivacyRequest::query()->findOrFail($request->id))->status)
            ->toBe(PrivacyRequestStatus::Processing);
    }
})->with(['deleted', 'reused id', 'subject id', 'subject type', 'type']);

it('preserves independent resolution and delivery evidence in both sequential orderings', function (bool $resolveFirst): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Independent evidence']);
    $registry = app(PrivacySubjectEraserRegistry::class);
    $registry->register('scoped', static fn (Model $subject): int => 0, honoursRetainedScopes: true);
    RegisterPrivacyReviewCandidatesAction::run($subject, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    $candidate = PrivacyReviewCandidate::query()->sole();
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    if ($resolveFirst) {
        ResolvePrivacyReviewCandidateAction::run($candidate, PrivacyReviewResolution::Retain, $subject, 'CASE-RETAIN');
    }
    $delivery = RecordPrivacyReviewDeliveryAction::run($candidate, $request, $subject, 'CASE-DELIVERY');
    $audit = $delivery->refresh()->getAttributes();
    if (! $resolveFirst) {
        ResolvePrivacyReviewCandidateAction::run($candidate, PrivacyReviewResolution::Retain, $subject, 'CASE-RETAIN');
    }
    expect($candidate->refresh()->resolution)->toBe(PrivacyReviewResolution::Retain)
        ->and($candidate->resolution_note)->toBe('CASE-RETAIN')
        ->and($delivery->refresh()->getAttributes())->toBe($audit)
        ->and($registry->unresolvedCandidates($subject, 'access', $request->id))->toBeEmpty()
        ->and($registry->unresolvedCandidates($subject, 'delete'))->toBeEmpty()
        ->and($registry->unresolvedCandidates($subject, 'export', $request->id)->modelKeys())->toBe([$candidate->id]);
})->with([true, false]);

it('consumes deliveries only when every candidate is ready and keeps fulfilled retries idempotent', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Multiple deliveries']);
    RegisterPrivacyReviewCandidatesAction::run($subject, [
        new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match'),
        new PrivacyReviewCandidateData('scoped', 'order', 8, 'email_match'),
    ]);
    $candidates = PrivacyReviewCandidate::query()->orderBy('id')->get();
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    $first = RecordPrivacyReviewDeliveryAction::run($candidates[0], $request, $subject, 'CASE-FIRST');
    expect(MarkPrivacyRequestFulfilledAction::run($request)->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($first->refresh()->consumed_at)->toBeNull();
    $second = RecordPrivacyReviewDeliveryAction::run($candidates[1], $request, $subject, 'CASE-SECOND');
    expect(MarkPrivacyRequestFulfilledAction::run($request)->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($first->refresh()->consumed_at)->not->toBeNull()
        ->and($second->refresh()->consumed_at)->not->toBeNull();
    $audit = $first->getAttributes();
    $fulfilledAt = $request->getRawOriginal('fulfilled_at');
    expect($fulfilledAt)->not->toBeNull();
    $this->travel(1)->hours();
    expect(MarkPrivacyRequestFulfilledAction::run($request)->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($request->getRawOriginal('fulfilled_at'))->toBe($fulfilledAt)
        ->and($first->refresh()->getAttributes())->toBe($audit);
});

it('rolls back delivery consumption when an updating listener cancels fulfilment and permits retry', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Cancelled save']);
    RegisterPrivacyReviewCandidatesAction::run($subject, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Export), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    $delivery = RecordPrivacyReviewDeliveryAction::run(PrivacyReviewCandidate::query()->sole(), $request, $subject, 'CASE-RETRY');
    $dispatcher = PrivacyRequest::getEventDispatcher();
    if ($dispatcher === null) {
        throw new LogicException('The test requires model events.');
    }
    PrivacyRequest::setEventDispatcher(clone $dispatcher);
    PrivacyRequest::updating(static fn (PrivacyRequest $request): ?bool => $request->status === PrivacyRequestStatus::Fulfilled ? false : null);
    try {
        expect(fn () => MarkPrivacyRequestFulfilledAction::run($request))->toThrow(LogicException::class)
            ->and($request->refresh()->status)->toBe(PrivacyRequestStatus::Processing)
            ->and($request->fulfilled_at)->toBeNull()
            ->and($delivery->refresh()->consumed_at)->toBeNull();
    } finally {
        PrivacyRequest::setEventDispatcher($dispatcher);
    }
    expect(MarkPrivacyRequestFulfilledAction::run($request)->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($delivery->refresh()->consumed_at)->not->toBeNull()
        ->and(PrivacyReviewDelivery::query()->count())->toBe(1);
});

it('allows replacement delivery for the live scope while preserving incompatible history', function (string $change): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Replacement delivery']);
    RegisterPrivacyReviewCandidatesAction::run($subject, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    $candidate = PrivacyReviewCandidate::query()->sole();
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Export), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    $old = RecordPrivacyReviewDeliveryAction::run($candidate, $request, $subject, 'CASE-OLD');
    $audit = $old->refresh()->getAttributes();
    if ($change === 'reused id') {
        $attributes = $request->getAttributes();
        $request->delete();
        $attributes['reference'] = (string) Str::ulid();
        DB::table($request->getTable())->insert($attributes);
        $request = PrivacyRequest::query()->findOrFail($request->id);
    } else {
        $request->update(['type' => PrivacyRequestType::Access]);
    }
    expect(BuildPrivacyExportAction::run($subject, $request->type->value, $request->id)->isComplete())->toBeFalse();
    $fresh = RecordPrivacyReviewDeliveryAction::run($candidate, $request, $subject, 'CASE-FRESH');
    expect(BuildPrivacyExportAction::run($subject, $request->type->value, $request->id)->isComplete())->toBeTrue()
        ->and($fresh->request_reference)->toBe($request->reference)
        ->and($fresh->operation)->toBe($request->type->value)
        ->and($old->refresh()->getAttributes())->toBe($audit)
        ->and(PrivacyReviewDelivery::query()->count())->toBe(2)
        ->and(fn () => RecordPrivacyReviewDeliveryAction::run($candidate, $request, $subject, 'CASE-DUPLICATE'))->toThrow(LogicException::class);
})->with(['reused id', 'operation']);

it('refuses delivery outside Processing and preserves an existing audit', function (PrivacyRequestStatus $status): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Inactive handling']);
    RegisterPrivacyReviewCandidatesAction::run($subject, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    $candidate = PrivacyReviewCandidate::query()->sole();
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    $old = RecordPrivacyReviewDeliveryAction::run($candidate, $request, $subject, 'CASE-OLD');
    $request->update(['status' => $status]);

    expect($old->refresh()->consumed_at)->not->toBeNull()
        ->and(BuildPrivacyExportAction::run($subject, 'access', $request->id)->isComplete())->toBeFalse()
        ->and(fn () => RecordPrivacyReviewDeliveryAction::run($candidate, $request, $subject, 'CASE-INACTIVE'))->toThrow(InvalidArgumentException::class)
        ->and(PrivacyReviewDelivery::query()->count())->toBe(1);
})->with([PrivacyRequestStatus::Submitted, PrivacyRequestStatus::Verifying, PrivacyRequestStatus::Fulfilled, PrivacyRequestStatus::Rejected, PrivacyRequestStatus::Cancelled]);

it('refuses fulfilment from every non-active incomplete status', function (PrivacyRequestStatus $status, PrivacyRequestType $type): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Inactive fulfilment']);
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: $type), subject: $subject);
    $request->update(['status' => $status]);
    $before = $request->refresh()->getAttributes();

    expect(fn () => MarkPrivacyRequestFulfilledAction::run($request))->toThrow(LogicException::class)
        ->and($request->refresh()->getAttributes())->toBe($before)
        ->and($subject->fresh())->not->toBeNull();
})->with([PrivacyRequestStatus::Submitted, PrivacyRequestStatus::Verifying, PrivacyRequestStatus::Rejected, PrivacyRequestStatus::Cancelled])
    ->with(PrivacyRequestType::cases());

it('keeps delivery available when a direct terminal status update is cancelled', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Cancelled rejection']);
    RegisterPrivacyReviewCandidatesAction::run($subject, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Export), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    $delivery = RecordPrivacyReviewDeliveryAction::run(PrivacyReviewCandidate::query()->sole(), $request, $subject, 'CASE-AVAILABLE');
    $dispatcher = PrivacyRequest::getEventDispatcher();
    if ($dispatcher === null) {
        throw new LogicException('The test requires model events.');
    }
    PrivacyRequest::setEventDispatcher(clone $dispatcher);
    PrivacyRequest::updating(static fn (): bool => false);
    try {
        expect($request->update(['status' => PrivacyRequestStatus::Cancelled]))->toBeFalse()
            ->and($request->refresh()->status)->toBe(PrivacyRequestStatus::Processing)
            ->and($delivery->refresh()->consumed_at)->toBeNull()
            ->and(BuildPrivacyExportAction::run($subject, 'export', $request->id)->isComplete())->toBeTrue();
    } finally {
        PrivacyRequest::setEventDispatcher($dispatcher);
    }
});

it('invalidates every unconsumed scope for a request when its handling cycle ends', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'All delivery scopes']);
    RegisterPrivacyReviewCandidatesAction::run($subject, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    $candidate = PrivacyReviewCandidate::query()->sole();
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Export), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    $export = RecordPrivacyReviewDeliveryAction::run($candidate, $request, $subject, 'CASE-EXPORT');
    $request->update(['type' => PrivacyRequestType::Access]);
    $access = RecordPrivacyReviewDeliveryAction::run($candidate, $request, $subject, 'CASE-ACCESS');
    $request->update(['status' => PrivacyRequestStatus::Cancelled]);
    $request->update(['status' => PrivacyRequestStatus::Processing, 'type' => PrivacyRequestType::Export]);

    expect($export->refresh()->consumed_at)->not->toBeNull()
        ->and($access->refresh()->consumed_at)->not->toBeNull()
        ->and(PrivacyReviewDelivery::query()->count())->toBe(2)
        ->and(BuildPrivacyExportAction::run($subject, 'export', $request->id)->isComplete())->toBeFalse()
        ->and(MarkPrivacyRequestFulfilledAction::run($request)->status)->toBe(PrivacyRequestStatus::Processing);
});

it('invalidates delivery evidence even when an updated observer refreshes the model', function (): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Refreshing observer']);
    RegisterPrivacyReviewCandidatesAction::run($subject, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Export), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);
    $delivery = RecordPrivacyReviewDeliveryAction::run(PrivacyReviewCandidate::query()->sole(), $request, $subject, 'CASE-REFRESH');
    $dispatcher = PrivacyRequest::getEventDispatcher();
    if ($dispatcher === null) {
        throw new LogicException('The test requires model events.');
    }
    PrivacyRequest::setEventDispatcher(clone $dispatcher);
    PrivacyRequest::updated(static function (PrivacyRequest $model): void {
        $model->refresh();
    });
    try {
        $request->update(['status' => PrivacyRequestStatus::Rejected]);
    } finally {
        PrivacyRequest::setEventDispatcher($dispatcher);
    }

    expect($request->refresh()->status)->toBe(PrivacyRequestStatus::Rejected)
        ->and($delivery->refresh()->consumed_at)->not->toBeNull();

    $request->update(['status' => PrivacyRequestStatus::Processing]);
    expect(BuildPrivacyExportAction::run($subject, 'export', $request->id)->isComplete())->toBeFalse();
});

it('locks candidates for the live subject when fulfilment starts from a stale request instance', function (): void {
    $first = PrivacyCenterTestSubject::query()->create(['name' => 'Stale subject A']);
    $second = PrivacyCenterTestSubject::query()->create(['name' => 'Stale subject B']);
    RegisterPrivacyReviewCandidatesAction::run($second, [new PrivacyReviewCandidateData('scoped', 'order', 7, 'email_match')]);
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Export), subject: $first);
    MarkPrivacyRequestVerifiedAction::run($request);
    $stale = PrivacyRequest::query()->findOrFail($request->id);

    // The stored request moves to subject B while the caller still holds subject A.
    $request->update(['subject_type' => $second->getMorphClass(), 'subject_id' => $second->getKey()]);

    // Subject B has an unresolved candidate and no delivery, so fulfilment must hold,
    // and the candidate lookup must follow the live tuple rather than the stale one.
    $queries = [];
    DB::listen(static function ($query) use (&$queries): void {
        $queries[] = $query->sql . ' ' . json_encode($query->bindings);
    });
    MarkPrivacyRequestFulfilledAction::run($stale);

    expect($request->refresh()->status)->toBe(PrivacyRequestStatus::Processing)
        ->and(collect($queries)->contains(static fn (string $sql): bool => str_contains($sql, 'privacy_review_candidates')
            && str_contains($sql, (string) (is_scalar($second->getKey()) ? $second->getKey() : ''))))->toBeTrue();
});
