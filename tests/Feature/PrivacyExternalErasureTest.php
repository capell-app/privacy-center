<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Actions\MarkPrivacyRequestFulfilledAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestVerifiedAction;
use Capell\PrivacyCenter\Actions\OpenPrivacyRequestAction;
use Capell\PrivacyCenter\Actions\ResolvePrivacyReviewCandidateAction;
use Capell\PrivacyCenter\Data\PrivacyRequestData;
use Capell\PrivacyCenter\Data\PrivacyReviewCandidateData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Exceptions\PrivacyManualReviewRequiredException;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Capell\PrivacyCenter\Tests\Fixtures\PrivacyCenterTestSubject;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;

require_once __DIR__ . '/../autoload.php';

uses(PrivacyCenterTestCase::class);

beforeEach(function (): void {
    $this->operator = new User;
    $this->operator->forceFill(['id' => 78]);
    $this->operator->exists = true;
    $this->actingAs($this->operator);
    Gate::before(static fn (): bool => true);
    $this->subject = PrivacyCenterTestSubject::query()->create(['name' => 'External erasure subject']);
});

function privacyExternalErasureRequest(PrivacyCenterTestSubject $subject): PrivacyRequest
{
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Delete), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);

    return $request;
}

it('holds an erasure while another system still holds the data, and fulfils it once that is resolved', function (): void {
    $state = new class
    {
        public int $erasures = 0;

        public int $preparations = 0;
    };
    resolve(PrivacySubjectEraserRegistry::class)->register(
        'mailer',
        static function () use ($state): int {
            $state->erasures++;

            return 1;
        },
        prepareErasure: static function () use ($state): array {
            $state->preparations++;

            // The contributor keeps reporting the external copy; the operator's resolution settles it.
            return [new PrivacyReviewCandidateData('mailer', 'mailing_contact', 7, 'external_copy')];
        },
    );
    $request = privacyExternalErasureRequest($this->subject);

    $held = MarkPrivacyRequestFulfilledAction::run($request);
    $candidate = PrivacyReviewCandidate::query()->sole();

    expect($held->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($held->fulfilled_at)->toBeNull()
        ->and($held->workflow_payload)->toMatchArray([
            'requires_manual_review' => true,
            'erasure_completed' => false,
            'review_contributor' => 'mailer',
        ])
        // Nothing local is erased while the external copy is outstanding.
        ->and($state->erasures)->toBe(0)
        ->and($candidate->contributor)->toBe('mailer')
        ->and($candidate->candidate_type)->toBe('mailing_contact')
        ->and($candidate->reason)->toBe('external_copy')
        ->and($candidate->resolution)->toBeNull();

    ResolvePrivacyReviewCandidateAction::run($candidate, PrivacyReviewResolution::Erased, $this->operator, 'deleted-at-mailer');
    $fulfilled = MarkPrivacyRequestFulfilledAction::run($request);

    expect($fulfilled->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($fulfilled->workflow_payload['erasure_completed'] ?? null)->toBeTrue()
        ->and($state->erasures)->toBe(1)
        ->and($state->preparations)->toBe(2);
});

it('starts no external erasure while another contributor still holds the request', function (): void {
    $state = new class
    {
        public int $preparations = 0;
    };
    $registry = resolve(PrivacySubjectEraserRegistry::class);
    $registry->register('ownership', static fn (): int => 0, static fn (): bool => true);
    $registry->register('mailer', static fn (): int => 0, prepareErasure: static function () use ($state): array {
        $state->preparations++;

        return [];
    });

    $held = MarkPrivacyRequestFulfilledAction::run(privacyExternalErasureRequest($this->subject));

    expect($held->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($held->workflow_payload['review_contributor'] ?? null)->toBe('ownership')
        ->and($state->preparations)->toBe(0);
});

it('refuses an external erasure reported under another contributor\'s key', function (): void {
    resolve(PrivacySubjectEraserRegistry::class)->register(
        'mailer',
        static fn (): int => 0,
        prepareErasure: static fn (): array => [new PrivacyReviewCandidateData('someone-else', 'mailing_contact', 7, 'external_copy')],
    );

    expect(fn () => resolve(PrivacySubjectEraserRegistry::class)->prepareErasure($this->subject))
        ->toThrow(InvalidArgumentException::class, 'Privacy erasure contributor scope does not match its registry key.')
        ->and(PrivacyReviewCandidate::query()->count())->toBe(0);
});

it('refuses a preparation that reports anything but an external copy', function (): void {
    resolve(PrivacySubjectEraserRegistry::class)->register(
        'mailer',
        static fn (): int => 0,
        prepareErasure: static fn (): array => [new PrivacyReviewCandidateData('mailer', 'mailing_contact', 7, 'email_match')],
    );

    expect(fn () => resolve(PrivacySubjectEraserRegistry::class)->prepareErasure($this->subject))
        ->toThrow(InvalidArgumentException::class, 'Privacy erasure preparation reports only external copies.');
});

it('holds only an erasure for a copy another system keeps, never access or export', function (): void {
    $registry = resolve(PrivacySubjectEraserRegistry::class);
    $registry->register(
        'mailer',
        static fn (): int => 0,
        prepareErasure: static fn (): array => [new PrivacyReviewCandidateData('mailer', 'mailing_contact', 7, 'external_copy')],
    );

    expect(fn () => $registry->prepareErasure($this->subject))->toThrow(PrivacyManualReviewRequiredException::class);
    $candidate = PrivacyReviewCandidate::query()->sole();

    // The copy stays outstanding, as a provider hold can for as long as nobody purges it.
    expect($candidate->resolution)->toBeNull()
        ->and($registry->unresolvedCandidates($this->subject, 'delete'))->toHaveCount(1)
        ->and($registry->unresolvedCandidates($this->subject, 'access'))->toBeEmpty()
        ->and($registry->unresolvedCandidates($this->subject, 'export'))->toBeEmpty()
        ->and($registry->blockedOperations($candidate))->toBe(['delete']);

    $registry->assertReady($this->subject, 'access');
    $registry->assertReady($this->subject, 'export');
});
