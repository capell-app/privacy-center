<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Exceptions;

use Capell\PrivacyCenter\Data\PrivacyReviewCandidateData;
use RuntimeException;

final class PrivacyManualReviewRequiredException extends RuntimeException
{
    /** @param list<PrivacyReviewCandidateData> $candidates */
    public function __construct(
        public readonly string $contributor,
        public readonly array $candidates = [],
    ) {
        parent::__construct('Privacy contributor requires manual ownership review: ' . $contributor);
    }
}
