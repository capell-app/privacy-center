<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Capell\Core\Contracts\Privacy\PrivacyReviewResolutions;
use Capell\Core\Data\Privacy\PrivacySubject;
use Illuminate\Database\Eloquent\Model;
use Override;

/** Gives Core erasers the outcomes Privacy Center reviewers recorded for their candidates. */
final readonly class PrivacyCenterReviewResolutions implements PrivacyReviewResolutions
{
    public function __construct(private PrivacySubjectEraserRegistry $registry) {}

    #[Override]
    public function for(PrivacySubject $subject, string $contributor, string $candidateType): array
    {
        // Review candidates are recorded against a subject record; an email-only subject has none.
        if (! $subject->model instanceof Model) {
            return [];
        }

        return $this->registry->resolutionsFor($subject->model, $contributor, $candidateType);
    }
}
