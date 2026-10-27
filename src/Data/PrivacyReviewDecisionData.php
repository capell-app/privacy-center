<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Data;

use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Spatie\LaravelData\Data;

final class PrivacyReviewDecisionData extends Data
{
    public function __construct(
        public int $candidateId,
        public PrivacyReviewResolution $resolution,
        public string $caseReference,
        public bool $confirmed,
    ) {}
}
