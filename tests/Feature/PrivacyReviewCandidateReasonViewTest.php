<?php

declare(strict_types=1);

use Capell\PrivacyCenter\Data\PrivacyReviewItemData;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;

uses(PrivacyCenterTestCase::class);

function reviewItemWithReason(string $reason): PrivacyReviewItemData
{
    return new PrivacyReviewItemData(
        resolutions: [],
        id: 1,
        contributor: 'newsletter',
        candidateType: 'subscriber',
        candidateId: 7,
        reason: $reason,
        blockedOperations: ['delete'],
        resolution: null,
        resolvedAt: null,
        resolverType: null,
        resolverId: null,
        resolvedVia: null,
        caseReference: null,
        deliveries: [],
    );
}

it('explains each hold reason with a label and next step instead of the raw code', function (string $reason): void {
    $html = view('capell-privacy-center::filament.review-candidates', ['items' => [reviewItemWithReason($reason)]])->render();

    expect($html)
        ->toContain(e(__('capell-privacy-center::review.reasons.' . $reason . '.label')))
        ->toContain(e(__('capell-privacy-center::review.reasons.' . $reason . '.hint')))
        ->not->toContain('>' . $reason . '<')
        ->not->toContain($reason);
})->with(['email_match', 'foreign_descendant', 'external_copy', 'unscoped']);

it('shows a safe fallback for a reason it does not recognise', function (): void {
    $html = view('capell-privacy-center::filament.review-candidates', ['items' => [reviewItemWithReason('mystery_reason')]])->render();

    expect($html)
        ->toContain(e(__('capell-privacy-center::review.reasons.unknown.label')))
        ->toContain(e(__('capell-privacy-center::review.reasons.unknown.hint')))
        ->not->toContain('mystery_reason');
});
