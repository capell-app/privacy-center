<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Actions\RegisterPrivacyReviewCandidatesAction;
use Capell\PrivacyCenter\Actions\ResolvePrivacyReviewCandidateAction;
use Capell\PrivacyCenter\Data\PrivacyReviewCandidateData;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Capell\PrivacyCenter\Tests\Fixtures\PrivacyCenterTestSubject;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Illuminate\Database\Eloquent\Model;

require_once __DIR__ . '/../autoload.php';

uses(PrivacyCenterTestCase::class);

it('enforces the documented durable resolution audit channels', function (PrivacyReviewResolution $resolution, string $via, bool $allowed): void {
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Channel review']);
    resolve(PrivacySubjectEraserRegistry::class)->register('scoped', static fn (Model $subject): int => 0, honoursRetainedScopes: true);
    RegisterPrivacyReviewCandidatesAction::run($subject, [
        new PrivacyReviewCandidateData('scoped', 'order', 1, 'email_match'),
    ]);
    $candidate = PrivacyReviewCandidate::query()->sole();

    if (! $allowed) {
        expect(fn (): mixed => ResolvePrivacyReviewCandidateAction::run($candidate, $resolution, $subject, 'CASE-CHANNEL-1', $via))
            ->toThrow(InvalidArgumentException::class);
        expect($candidate->refresh()->resolution)->toBeNull()
            ->and($candidate->resolved_via)->toBeNull()
            ->and($candidate->resolved_at)->toBeNull();

        return;
    }

    ResolvePrivacyReviewCandidateAction::run($candidate, $resolution, $subject, 'CASE-CHANNEL-1', $via);

    expect($candidate->refresh()->resolution)->toBe($resolution)
        ->and($candidate->resolved_via)->toBe($via)
        ->and($candidate->resolver_id)->toBe($subject->getKey())
        ->and($candidate->resolution_note)->toBe('CASE-CHANNEL-1')
        ->and($candidate->resolved_at)->not->toBeNull();
})->with([
    'linked ownership workflow' => [PrivacyReviewResolution::Linked, 'link', true],
    'linked console refused' => [PrivacyReviewResolution::Linked, 'console', false],
    'linked admin refused' => [PrivacyReviewResolution::Linked, 'admin', false],
    'unrelated ownership workflow' => [PrivacyReviewResolution::Unrelated, 'link', true],
    'unrelated console' => [PrivacyReviewResolution::Unrelated, 'console', true],
    'unrelated admin' => [PrivacyReviewResolution::Unrelated, 'admin', true],
    'retain ownership workflow refused' => [PrivacyReviewResolution::Retain, 'link', false],
    'retain console' => [PrivacyReviewResolution::Retain, 'console', true],
    'retain admin' => [PrivacyReviewResolution::Retain, 'admin', true],
    'erased ownership workflow refused' => [PrivacyReviewResolution::Erased, 'link', false],
    'erased console' => [PrivacyReviewResolution::Erased, 'console', true],
    'erased admin' => [PrivacyReviewResolution::Erased, 'admin', true],
]);
