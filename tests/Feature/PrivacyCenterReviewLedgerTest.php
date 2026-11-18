<?php

declare(strict_types=1);

use Capell\Core\Contracts\Privacy\PrivacyReviewLedger;
use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\PrivacyCenter\Actions\RegisterPrivacyReviewCandidatesAction;
use Capell\PrivacyCenter\Actions\ResolvePrivacyReviewCandidateAction;
use Capell\PrivacyCenter\Data\PrivacyReviewCandidateData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Support\PrivacyCenterReviewLedger;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Capell\PrivacyCenter\Tests\Fixtures\PrivacyCenterTestSubject;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Illuminate\Database\Eloquent\Model;

require_once __DIR__ . '/../autoload.php';

uses(PrivacyCenterTestCase::class);

/** @param list<int> $candidateIds */
function reviewLedgerSubjectWithHolds(string $name, string $contributor, array $candidateIds): PrivacyCenterTestSubject
{
    $subject = PrivacyCenterTestSubject::query()->create(['name' => $name]);
    RegisterPrivacyReviewCandidatesAction::run($subject, array_map(
        static fn (int $candidateId): PrivacyReviewCandidateData => new PrivacyReviewCandidateData($contributor, 'order', $candidateId, 'email_match'),
        $candidateIds,
    ));

    return $subject;
}

it('is the review ledger packages read and settle holds through', function (): void {
    expect(resolve(PrivacyReviewLedger::class)::class)->toBe(PrivacyCenterReviewLedger::class);
});

it('lists records reviewers retained for a contributor across every person', function (): void {
    resolve(PrivacySubjectEraserRegistry::class)->register('scoped', static fn (Model $subject): int => 0, honoursRetainedScopes: true);
    $first = reviewLedgerSubjectWithHolds('First', 'scoped', [1, 2]);
    $second = reviewLedgerSubjectWithHolds('Second', 'scoped', [3]);
    foreach (PrivacyReviewCandidate::query()->whereIn('candidate_id', [1, 3])->get() as $candidate) {
        ResolvePrivacyReviewCandidateAction::run($candidate, PrivacyReviewResolution::Retain, $first, 'CASE-RETAIN-1', 'console');
    }
    reviewLedgerSubjectWithHolds('Other contributor', 'unscoped-contributor', [9]);

    expect(resolve(PrivacyReviewLedger::class)->retained('scoped'))->toBe(['order' => [1, 3]])
        ->and(resolve(PrivacyReviewLedger::class)->retained('nobody'))->toBe([])
        ->and($second->exists)->toBeTrue();
});

it('returns open holds with the person whose request holds them, and delivered ones only when asked', function (): void {
    $subject = reviewLedgerSubjectWithHolds('Owner', 'customer-portal', [4, 5]);
    PrivacyReviewCandidate::query()->where('candidate_id', 5)->update(['resolution' => PrivacyReviewResolution::Delivered->value, 'resolved_at' => now()]);
    $ledger = resolve(PrivacyReviewLedger::class);

    $unsettled = $ledger->open('customer-portal', 'order', [4, 5]);
    $withDelivered = $ledger->open('customer-portal', 'order', [4, 5], includeDelivered: true);

    expect(array_map(static fn ($review): int => $review->candidateId, $unsettled))->toBe([4])
        ->and($unsettled[0]->isFor($subject))->toBeTrue()
        ->and(array_map(static fn ($review): int => $review->candidateId, $withDelivered))->toBe([4, 5])
        ->and($ledger->open('customer-portal', 'order', []))->toBe([]);
});

it('leaves out holds whose request is no longer in progress when asked', function (): void {
    $subject = reviewLedgerSubjectWithHolds('Requester', 'newsletter', [6]);
    $request = PrivacyRequest::query()->create([
        'reference' => 'PR-LEDGER-OPEN',
        'type' => PrivacyRequestType::Delete,
        'status' => PrivacyRequestStatus::Processing,
        'submitted_at' => now(),
        'subject_type' => $subject->getMorphClass(),
        'subject_id' => $subject->getKey(),
    ]);
    $ledger = resolve(PrivacyReviewLedger::class);

    expect($ledger->open('newsletter', 'order', [6], onOpenRequestsOnly: true))->toHaveCount(1);

    $request->forceFill(['status' => PrivacyRequestStatus::Cancelled])->save();

    expect($ledger->open('newsletter', 'order', [6], onOpenRequestsOnly: true))->toBe([])
        ->and($ledger->open('newsletter', 'order', [6]))->toHaveCount(1);
});

it('settles a hold and reports false when a reviewer settled it first', function (): void {
    $subject = reviewLedgerSubjectWithHolds('Settled', 'mailer', [7]);
    $ledger = resolve(PrivacyReviewLedger::class);
    [$review] = $ledger->open('mailer', 'order', [7]);

    expect($ledger->resolve($review, PrivacyReviewLedger::RESOLUTION_ERASED, $subject, 'CASE-ERASED-1', 'console'))->toBeTrue()
        ->and(PrivacyReviewCandidate::query()->sole()->resolution)->toBe(PrivacyReviewResolution::Erased)
        ->and($ledger->resolve($review, PrivacyReviewLedger::RESOLUTION_ERASED, $subject, 'CASE-ERASED-2', 'console'))->toBeFalse()
        ->and(PrivacyReviewCandidate::query()->sole()->resolution_note)->toBe('CASE-ERASED-1');
});

it('throws for a resolution the hold does not accept', function (): void {
    $subject = reviewLedgerSubjectWithHolds('Refused', 'mailer', [8]);
    $ledger = resolve(PrivacyReviewLedger::class);
    [$review] = $ledger->open('mailer', 'order', [8]);

    expect(fn (): bool => $ledger->resolve($review, PrivacyReviewLedger::RESOLUTION_LINKED, $subject, 'CASE-LINK-1', 'console'))
        ->toThrow(InvalidArgumentException::class);
});

it('lists the records already held for a person and nothing for an email-only request', function (): void {
    $subject = reviewLedgerSubjectWithHolds('Held', 'newsletter', [10, 11]);
    reviewLedgerSubjectWithHolds('Someone else', 'newsletter', [12]);
    $ledger = resolve(PrivacyReviewLedger::class);

    expect($ledger->held(PrivacySubject::forModel($subject), 'newsletter', 'order'))->toBe([10, 11])
        ->and($ledger->held(PrivacySubject::forEmail('held@example.test'), 'newsletter', 'order'))->toBe([]);
});
